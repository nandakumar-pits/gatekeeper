<?php

namespace App\Service;

use App\Entity\LoginOtp;
use App\Entity\User;
use App\Repository\LoginOtpRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactory;

class OtpService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly LoginOtpRepository $otps,
        private readonly UserRepository $users,
        private readonly AdminEmails $adminEmails,
        private readonly Notifier $notifier,
        private readonly ClockInterface $clock,
        #[Autowire(service: 'limiter.otp_email')]
        private readonly RateLimiterFactory $emailLimiter,
        #[Autowire(service: 'limiter.otp_ip')]
        private readonly RateLimiterFactory $ipLimiter,
        private readonly string $appSecret,
        private readonly int $otpTtlMinutes,
    ) {
    }

    /** Who may log in: active users, plus the admins from ADMIN_EMAILS. */
    public function canLogIn(string $email): bool
    {
        if ($this->adminEmails->isAdmin($email)) {
            return true;
        }
        $user = $this->users->findOneByEmail($email);

        return $user !== null && $user->isActive();
    }

    /**
     * Sends a code when the email may log in. Does nothing otherwise, so the caller
     * answers the same way whether the email exists or not.
     */
    public function issue(string $email, ?string $ip): void
    {
        $email = User::normalizeEmail($email);

        $limits = [$this->emailLimiter->create($email)];
        if ($ip !== null) {
            $limits[] = $this->ipLimiter->create($ip);
        }
        foreach ($limits as $limiter) {
            $limit = $limiter->consume();
            if (!$limit->isAccepted()) {
                throw new TooManyRequestsHttpException(max(1, $limit->getRetryAfter()->getTimestamp() - time()), 'Too many login codes requested. Try again later.');
            }
        }

        if (!filter_var($email, \FILTER_VALIDATE_EMAIL) || !$this->canLogIn($email)) {
            return;
        }

        $now = $this->clock->now();
        $this->otps->invalidateAll($email, $now);
        $this->otps->deleteExpiredBefore($now->modify('-1 day'));

        $code = str_pad((string) random_int(0, 999999), 6, '0', \STR_PAD_LEFT);
        $this->em->persist(new LoginOtp($email, $this->hash($email, $code), $now, $now->modify(sprintf('+%d minutes', $this->otpTtlMinutes))));
        $this->em->flush();

        $this->notifier->sendOtp($email, $code, $this->otpTtlMinutes);
    }

    /** Checks the newest code for this email. Each code works once, and at most 5 guesses are allowed. */
    public function verify(string $email, string $code): bool
    {
        $email = User::normalizeEmail($email);
        $otp = $this->otps->findLatestUnconsumed($email);
        $now = $this->clock->now();

        if ($otp === null || !$otp->isUsable($now)) {
            return false;
        }

        $otp->registerAttempt();
        $valid = hash_equals($otp->getCodeHash(), $this->hash($email, trim($code)));
        if ($valid) {
            $otp->consume($now);
        }
        $this->em->flush();

        return $valid;
    }

    private function hash(string $email, string $code): string
    {
        return hash_hmac('sha256', $email.'|'.$code, $this->appSecret);
    }
}
