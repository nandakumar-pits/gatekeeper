<?php

namespace App\Service;

use App\Entity\User;

/** Admins are the emails listed in the ADMIN_EMAILS env variable. */
final class AdminEmails
{
    /** @var list<string> */
    private array $emails;

    public function __construct(string $adminEmails)
    {
        $this->emails = array_values(array_filter(array_map(
            static fn (string $e) => User::normalizeEmail($e),
            explode(',', $adminEmails),
        )));
    }

    public function isAdmin(string $email): bool
    {
        return \in_array(User::normalizeEmail($email), $this->emails, true);
    }

    /** @return list<string> */
    public function all(): array
    {
        return $this->emails;
    }
}
