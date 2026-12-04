<?php

namespace App\Service;

use App\Entity\AccessRequest;
use App\Entity\RequestComment;
use App\Entity\User;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/** Every email the application sends. */
class Notifier
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        private readonly string $appUrl,
    ) {
    }

    public function requestUrl(AccessRequest $request): string
    {
        return rtrim($this->appUrl, '/').'/requests/'.$request->getId();
    }

    public function sendOtp(string $email, string $code, int $ttlMinutes): void
    {
        // A failed OTP mail must surface as an error: the user cannot log in without it.
        $this->mailer->send((new TemplatedEmail())
            ->to($email)
            ->subject('Your GateKeeper login code: '.$code)
            ->htmlTemplate('email/otp.html.twig')
            ->context(['code' => $code, 'ttl' => $ttlMinutes]));
    }

    public function requestCreated(AccessRequest $request): void
    {
        $this->send($request->getApprover(), sprintf('Access request: %s on %s by %s', $request->getApplication()->getName(), $request->getEnvironment()->getName(), $request->getRequester()->getName()), 'email/request_created.html.twig', $request);
    }

    public function requestDecided(AccessRequest $request): void
    {
        $this->send($request->getRequester(), sprintf('Your access request was %s: %s on %s', $request->getStatus()->value, $request->getApplication()->getName(), $request->getEnvironment()->getName()), 'email/request_decided.html.twig', $request);
    }

    public function commentAdded(RequestComment $comment, User $recipient): void
    {
        $request = $comment->getRequest();
        $this->deliver($recipient, sprintf('New comment on %s on %s from %s', $request->getApplication()->getName(), $request->getEnvironment()->getName(), $comment->getAuthor()->getName()), 'email/request_comment.html.twig', [
            'request' => $request,
            'comment' => $comment,
        ]);
    }

    public function requestClosed(AccessRequest $request): void
    {
        $this->send($request->getRequester(), sprintf('Access closed: %s on %s', $request->getApplication()->getName(), $request->getEnvironment()->getName()), 'email/request_closed.html.twig', $request);
    }

    public function requestExpired(AccessRequest $request): void
    {
        $this->send($request->getRequester(), sprintf('Access request expired without a decision: %s on %s', $request->getApplication()->getName(), $request->getEnvironment()->getName()), 'email/request_expired.html.twig', $request);
    }

    /** @param list<AccessRequest> $requests */
    public function requestsReassigned(User $newApprover, array $requests): void
    {
        if ($requests === []) {
            return;
        }
        $first = $requests[0];
        $this->deliver($newApprover, sprintf('You are now responsible for %s on %s (%d open request%s)', $first->getApplication()->getName(), $first->getEnvironment()->getName(), \count($requests), \count($requests) === 1 ? '' : 's'), 'email/requests_reassigned.html.twig', [
            'requests' => $requests,
        ]);
    }

    /** @param list<AccessRequest> $requests */
    public function overdueDigest(User $approver, array $requests, \DateTimeImmutable $today): void
    {
        $this->deliver($approver, sprintf('Action needed: %d access grant%s past the end date', \count($requests), \count($requests) === 1 ? '' : 's'), 'email/overdue_digest.html.twig', [
            'requests' => $requests,
            'today' => $today,
        ]);
    }

    private function send(User $to, string $subject, string $template, AccessRequest $request): void
    {
        $this->deliver($to, $subject, $template, ['request' => $request]);
    }

    /** Notification mails must not roll back the action that triggered them: failures are logged. */
    private function deliver(User $to, string $subject, string $template, array $context): void
    {
        try {
            $this->mailer->send((new TemplatedEmail())
                ->to(new Address($to->getEmail(), $to->getName()))
                ->subject($subject)
                ->htmlTemplate($template)
                ->context($context + ['recipient' => $to]));
        } catch (TransportExceptionInterface $e) {
            $this->logger->error('Could not send "{subject}" to {email}: {error}', [
                'subject' => $subject,
                'email' => $to->getEmail(),
                'error' => $e->getMessage(),
            ]);
        }
    }
}
