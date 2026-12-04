<?php

namespace App\Http;

use App\Entity\AccessRequest;
use App\Entity\AccessRequestEvent;
use App\Entity\Application;
use App\Entity\Environment;
use App\Entity\RequestComment;
use App\Entity\User;
use App\Service\AccessRequestService;

/** Turns entities into the JSON arrays the Vue app reads. */
class Presenter
{
    public function __construct(
        private readonly AccessRequestService $requests,
    ) {
    }

    public function me(User $user): array
    {
        return $this->user($user) + ['isAdmin' => $user->isAdmin()];
    }

    public function user(?User $user): ?array
    {
        if ($user === null) {
            return null;
        }

        return [
            'id' => $user->getId(),
            'email' => $user->getEmail(),
            'name' => $user->getName(),
            'isActive' => $user->isActive(),
        ];
    }

    public function environment(Environment $environment): array
    {
        return [
            'id' => $environment->getId(),
            'name' => $environment->getName(),
            'sortOrder' => $environment->getSortOrder(),
            'isActive' => $environment->isActive(),
        ];
    }

    public function application(Application $application): array
    {
        return [
            'id' => $application->getId(),
            'name' => $application->getName(),
            'description' => $application->getDescription(),
            'url' => $application->getUrl(),
            'isActive' => $application->isActive(),
            /** Empty = all environments. */
            'environmentIds' => array_map(static fn (Environment $e) => $e->getId(), $application->getEnvironments()),
        ];
    }

    public function request(AccessRequest $request, User $viewer, bool $withEvents = false): array
    {
        $today = $this->requests->today();
        $data = [
            'id' => $request->getId(),
            'environment' => ['id' => $request->getEnvironment()->getId(), 'name' => $request->getEnvironment()->getName()],
            'application' => ['id' => $request->getApplication()->getId(), 'name' => $request->getApplication()->getName(), 'url' => $request->getApplication()->getUrl()],
            'requester' => $this->user($request->getRequester()),
            'approver' => $this->user($request->getApprover()),
            'description' => $request->getDescription(),
            'endDate' => $request->getEndDate()->format('Y-m-d'),
            'status' => $request->getStatus()->value,
            'overdue' => $request->isOverdue($today),
            'decisionNote' => $request->getDecisionNote(),
            'decidedAt' => $this->dateTime($request->getDecidedAt()),
            'decidedBy' => $this->user($request->getDecidedBy()),
            'closeNote' => $request->getCloseNote(),
            'closedAt' => $this->dateTime($request->getClosedAt()),
            'closedBy' => $this->user($request->getClosedBy()),
            'reminderCount' => $request->getReminderCount(),
            'lastReminderAt' => $this->dateTime($request->getLastReminderAt()),
            'createdAt' => $this->dateTime($request->getCreatedAt()),
            'deletedAt' => $this->dateTime($request->getDeletedAt()),
            'deletedBy' => $this->user($request->getDeletedBy()),
            'can' => [
                'delete' => $this->requests->canDelete($request, $viewer),
                'approve' => $this->requests->canDecide($request, $viewer),
                'reject' => $this->requests->canDecide($request, $viewer),
                'close' => $this->requests->canClose($request, $viewer),
                'cancel' => $this->requests->canCancel($request, $viewer),
                'comment' => $this->requests->canComment($request, $viewer),
                'edit' => $this->requests->canEdit($request, $viewer),
            ],
        ];

        if ($withEvents) {
            $data['comments'] = array_map(fn (RequestComment $c) => [
                'id' => $c->getId(),
                'author' => $this->user($c->getAuthor()),
                'body' => $c->getBody(),
                'createdAt' => $this->dateTime($c->getCreatedAt()),
            ], $request->getComments()->toArray());
            $data['events'] = array_map(fn (AccessRequestEvent $e) => [
                'id' => $e->getId(),
                'action' => $e->getAction()->value,
                'actor' => $this->user($e->getActor()),
                'note' => $e->getNote(),
                'createdAt' => $this->dateTime($e->getCreatedAt()),
            ], $request->getEvents()->toArray());
        }

        return $data;
    }

    /** @param iterable<AccessRequest> $requests */
    public function requests(iterable $requests, User $viewer): array
    {
        $out = [];
        foreach ($requests as $request) {
            $out[] = $this->request($request, $viewer);
        }

        return $out;
    }

    private function dateTime(?\DateTimeImmutable $date): ?string
    {
        return $date?->format(\DATE_ATOM);
    }
}
