<?php

namespace App\Service;

use App\Entity\AccessRequest;
use App\Entity\AccessRequestEvent;
use App\Entity\RequestComment;
use App\Entity\Responsibility;
use App\Entity\User;
use App\Enum\RequestAction;
use App\Enum\RequestStatus;
use App\Repository\AccessRequestRepository;
use App\Repository\ApplicationRepository;
use App\Repository\EnvironmentRepository;
use App\Repository\ResponsibilityRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/** The life of an access request: create, approve/reject, close, cancel, expire, remind. */
class AccessRequestService
{
    public const MAX_DESCRIPTION = 2000;
    public const MAX_NOTE = 1000;
    public const MAX_COMMENT = 2000;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AccessRequestRepository $requests,
        private readonly EnvironmentRepository $environments,
        private readonly ApplicationRepository $applications,
        private readonly ResponsibilityRepository $responsibilities,
        private readonly Notifier $notifier,
        private readonly ClockInterface $clock,
    ) {
    }

    public function today(): \DateTimeImmutable
    {
        return $this->clock->now()->setTime(0, 0);
    }

    public function create(User $requester, int $environmentId, int $applicationId, string $endDate, string $description): AccessRequest
    {
        $environment = $this->environments->find($environmentId);
        $application = $this->applications->find($applicationId);
        if ($environment === null || $application === null || !$environment->isActive() || !$application->isActive()) {
            throw new UnprocessableEntityHttpException('Choose an active environment and application.');
        }
        if (!$application->appliesTo($environment)) {
            throw new UnprocessableEntityHttpException(sprintf('%s is not available on %s.', $application->getName(), $environment->getName()));
        }

        $responsibility = $this->responsibilities->findOneFor($environment, $application);
        if ($responsibility === null) {
            throw new UnprocessableEntityHttpException(sprintf('No one is responsible for %s on %s yet. Ask an admin to assign someone.', $application->getName(), $environment->getName()));
        }

        $end = $this->parseEndDate($endDate);
        $description = $this->cleanDescription($description);

        if ($this->requests->findOpenDuplicate($requester, $environment, $application) !== null) {
            throw new ConflictHttpException(sprintf('You already have an open request for %s on %s.', $application->getName(), $environment->getName()));
        }

        $now = $this->clock->now();
        $request = new AccessRequest($requester, $environment, $application, $responsibility->getUser(), $description, $end, $now);
        $this->em->persist($request);
        $this->log($request, $requester, RequestAction::Created, null);
        $this->em->flush();

        $this->notifier->requestCreated($request);

        return $request;
    }

    private function parseEndDate(string $endDate): \DateTimeImmutable
    {
        $end = \DateTimeImmutable::createFromFormat('!Y-m-d', $endDate, $this->today()->getTimezone());
        if ($end === false || $end->format('Y-m-d') !== $endDate) {
            throw new UnprocessableEntityHttpException('End date must be a date (YYYY-MM-DD).');
        }
        if ($end < $this->today()) {
            throw new UnprocessableEntityHttpException('End date cannot be in the past.');
        }

        return $end;
    }

    private function cleanDescription(string $description): string
    {
        $description = trim($description);
        if ($description === '') {
            throw new UnprocessableEntityHttpException('Describe why you need this access.');
        }
        if (mb_strlen($description) > self::MAX_DESCRIPTION) {
            throw new UnprocessableEntityHttpException(sprintf('Description is limited to %d characters.', self::MAX_DESCRIPTION));
        }

        return $description;
    }

    /** Only the requester, and only while nobody has decided yet: a decided request is what the approver agreed to. */
    public function canEdit(AccessRequest $request, User $actor): bool
    {
        return !$request->isDeleted() && $request->getStatus() === RequestStatus::Pending && $this->same($actor, $request->getRequester());
    }

    /** Changes the reason and end date. The environment and application cannot change: cancel and request again. */
    public function edit(AccessRequest $request, User $actor, string $endDate, string $description): void
    {
        if (!$this->same($actor, $request->getRequester())) {
            throw new AccessDeniedHttpException('Only the requester can edit this request.');
        }
        if (!$this->canEdit($request, $actor)) {
            throw new ConflictHttpException('Only pending requests can be edited.');
        }

        $end = $this->parseEndDate($endDate);
        $description = $this->cleanDescription($description);

        $changes = [];
        if ($end != $request->getEndDate()) {
            $changes[] = sprintf('End date: %s → %s', $request->getEndDate()->format('Y-m-d'), $end->format('Y-m-d'));
        }
        if ($description !== $request->getDescription()) {
            $changes[] = 'Reason updated';
        }
        if ($changes === []) {
            return;
        }

        $request->edit($description, $end, $this->clock->now());
        $this->log($request, $actor, RequestAction::Edited, implode("\n", $changes));
        $this->em->flush();
    }

    /** Admins can decide any request; otherwise only the approver, also when they requested the access themselves. */
    public function canDecide(AccessRequest $request, User $actor): bool
    {
        return !$request->isDeleted() && $request->getStatus() === RequestStatus::Pending
            && ($actor->isAdmin() || $this->same($actor, $request->getApprover()));
    }

    public function canClose(AccessRequest $request, User $actor): bool
    {
        return !$request->isDeleted() && $request->getStatus() === RequestStatus::Approved
            && ($actor->isAdmin() || $this->same($actor, $request->getApprover()));
    }

    public function canCancel(AccessRequest $request, User $actor): bool
    {
        return !$request->isDeleted() && $request->getStatus() === RequestStatus::Pending && $this->same($actor, $request->getRequester());
    }

    public function canDelete(AccessRequest $request, User $actor): bool
    {
        return !$request->isDeleted() && $actor->isAdmin();
    }

    /** Hides a request from everyone but admins who ask for deleted ones. The row and its history stay. */
    public function delete(AccessRequest $request, User $actor): void
    {
        if (!$this->canDelete($request, $actor)) {
            throw new AccessDeniedHttpException('Only an admin can delete a request.');
        }

        $request->softDelete($actor, $this->clock->now());
        $this->log($request, $actor, RequestAction::Deleted, null);
        $this->em->flush();
    }

    /** The requester, the responsible person and admins can comment, until the request is deleted. */
    public function canComment(AccessRequest $request, User $actor): bool
    {
        return !$request->isDeleted() && $this->canView($request, $actor);
    }

    public function comment(AccessRequest $request, User $actor, string $body): RequestComment
    {
        if (!$this->canComment($request, $actor)) {
            throw new AccessDeniedHttpException('Only the requester or the responsible person can comment on this request.');
        }
        $body = trim($body);
        if ($body === '') {
            throw new UnprocessableEntityHttpException('Write a comment first.');
        }
        if (mb_strlen($body) > self::MAX_COMMENT) {
            throw new UnprocessableEntityHttpException(sprintf('A comment is limited to %d characters.', self::MAX_COMMENT));
        }

        $comment = new RequestComment($request, $actor, $body, $this->clock->now());
        $request->addComment($comment);
        $this->em->flush();

        // Tell the other people on the request. The author is never emailed about their own comment.
        $recipients = [];
        foreach ([$request->getRequester(), $request->getApprover()] as $person) {
            if (!$this->same($person, $actor) && $person->isActive() && !$person->isDeleted()) {
                $recipients[$person->getId()] = $person;
            }
        }
        foreach ($recipients as $person) {
            $this->notifier->commentAdded($comment, $person);
        }

        return $comment;
    }

    public function canView(AccessRequest $request, User $actor): bool
    {
        return $actor->isAdmin()
            || $this->same($actor, $request->getRequester())
            || $this->same($actor, $request->getApprover());
    }

    public function approve(AccessRequest $request, User $actor, ?string $note): void
    {
        $this->decide($request, $actor, RequestStatus::Approved, $note);
    }

    public function reject(AccessRequest $request, User $actor, ?string $note): void
    {
        $this->decide($request, $actor, RequestStatus::Rejected, $note);
    }

    private function decide(AccessRequest $request, User $actor, RequestStatus $status, ?string $note): void
    {
        if ($request->getStatus() !== RequestStatus::Pending) {
            throw new ConflictHttpException(sprintf('This request is already %s.', $request->getStatus()->value));
        }
        if (!$this->canDecide($request, $actor)) {
            throw new AccessDeniedHttpException('Only the responsible person or an admin can decide this request.');
        }

        $note = $this->cleanNote($note);
        $request->decide($status, $actor, $note, $this->clock->now());
        $this->log($request, $actor, $status === RequestStatus::Approved ? RequestAction::Approved : RequestAction::Rejected, $note);
        $this->em->flush();

        $this->notifier->requestDecided($request);
    }

    public function close(AccessRequest $request, User $actor, ?string $note): void
    {
        if ($request->getStatus() !== RequestStatus::Approved) {
            throw new ConflictHttpException('Only approved requests can be closed.');
        }
        if (!$this->canClose($request, $actor)) {
            throw new AccessDeniedHttpException('Only the responsible person or an admin can close this access.');
        }

        $note = $this->cleanNote($note);
        $request->close($actor, $note, $this->clock->now());
        $this->log($request, $actor, RequestAction::Closed, $note);
        $this->em->flush();

        $this->notifier->requestClosed($request);
    }

    public function cancel(AccessRequest $request, User $actor): void
    {
        if (!$this->canCancel($request, $actor)) {
            throw new ConflictHttpException('Only your own pending requests can be cancelled.');
        }

        $request->markStatus(RequestStatus::Cancelled, $this->clock->now());
        $this->log($request, $actor, RequestAction::Cancelled, null);
        $this->em->flush();
    }

    /**
     * Sets the responsible person for an environment + application, or removes it ($user = null).
     * Open requests move to the new person, who is told about them.
     */
    public function assignResponsibility(int $environmentId, int $applicationId, ?User $user, User $actor): ?Responsibility
    {
        $environment = $this->environments->find($environmentId);
        $application = $this->applications->find($applicationId);
        if ($environment === null || $application === null) {
            throw new UnprocessableEntityHttpException('Unknown environment or application.');
        }
        if ($user !== null && !$user->isActive()) {
            throw new UnprocessableEntityHttpException('Choose an active user.');
        }
        if ($user !== null && !$application->appliesTo($environment)) {
            throw new UnprocessableEntityHttpException(sprintf('%s is not available on %s.', $application->getName(), $environment->getName()));
        }

        $responsibility = $this->responsibilities->findOneFor($environment, $application);

        if ($user === null) {
            if ($responsibility !== null) {
                if ($this->requests->findOpenFor($environment, $application) !== []) {
                    throw new ConflictHttpException('There are open requests for this combination. Assign another person instead of removing the responsible one.');
                }
                $this->em->remove($responsibility);
                $this->em->flush();
            }

            return null;
        }

        if ($responsibility === null) {
            $responsibility = new Responsibility($environment, $application, $user);
            $this->em->persist($responsibility);
        } else {
            $responsibility->setUser($user);
        }

        $moved = [];
        foreach ($this->requests->findOpenFor($environment, $application) as $request) {
            if ($this->same($request->getApprover(), $user)) {
                continue;
            }
            $previous = $request->getApprover();
            $request->setApprover($user);
            $this->log($request, $actor, RequestAction::Reassigned, sprintf('From %s to %s', $previous->getName(), $user->getName()));
            $moved[] = $request;
        }
        $this->em->flush();

        $this->notifier->requestsReassigned($user, $moved);

        return $responsibility;
    }

    /** Pending requests whose end date passed without a decision are marked expired. */
    public function expirePending(): int
    {
        $now = $this->clock->now();
        $expired = $this->requests->findPendingPastEnd($this->today());
        foreach ($expired as $request) {
            $request->markStatus(RequestStatus::Expired, $now);
            $this->log($request, null, RequestAction::Expired, 'End date passed without a decision');
        }
        $this->em->flush();

        foreach ($expired as $request) {
            $this->notifier->requestExpired($request);
        }

        return \count($expired);
    }

    /**
     * One email per responsible person listing their approved access past its end date.
     * Requests already reminded today are skipped, so running it twice a day sends nothing new.
     *
     * @return array{approvers: int, requests: int}
     */
    public function remindOverdue(): array
    {
        $now = $this->clock->now();
        $byApprover = [];
        foreach ($this->requests->findOverdueToRemind($this->today()) as $request) {
            $byApprover[$request->getApprover()->getId()][] = $request;
        }

        $count = 0;
        foreach ($byApprover as $requests) {
            $this->notifier->overdueDigest($requests[0]->getApprover(), $requests, $this->today());
            foreach ($requests as $request) {
                $request->markReminded($now);
                $this->log($request, null, RequestAction::Reminded, sprintf('Reminder #%d sent to %s', $request->getReminderCount(), $request->getApprover()->getEmail()));
                ++$count;
            }
            $this->em->flush();
        }

        return ['approvers' => \count($byApprover), 'requests' => $count];
    }

    private function log(AccessRequest $request, ?User $actor, RequestAction $action, ?string $note): void
    {
        $request->addEvent(new AccessRequestEvent($request, $actor, $action, $note, $this->clock->now()));
    }

    private function cleanNote(?string $note): ?string
    {
        $note = $note !== null ? trim($note) : null;
        if ($note === '' || $note === null) {
            return null;
        }
        if (mb_strlen($note) > self::MAX_NOTE) {
            throw new UnprocessableEntityHttpException(sprintf('Note is limited to %d characters.', self::MAX_NOTE));
        }

        return $note;
    }

    private function same(User $a, User $b): bool
    {
        return $a->getId() !== null && $a->getId() === $b->getId();
    }
}
