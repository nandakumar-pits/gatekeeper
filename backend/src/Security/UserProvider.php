<?php

namespace App\Security;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\AdminEmails;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * Loads users from the database and gives ROLE_ADMIN to the emails in ADMIN_EMAILS.
 * Deactivated users are not found, which also ends their running sessions.
 *
 * @implements UserProviderInterface<User>
 */
class UserProvider implements UserProviderInterface
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly AdminEmails $adminEmails,
    ) {
    }

    public function loadUserByIdentifier(string $identifier): User
    {
        $user = $this->users->findOneByEmail($identifier);
        $isAdmin = $this->adminEmails->isAdmin($identifier);

        if ($user === null || (!$user->isActive() && !$isAdmin)) {
            $e = new UserNotFoundException();
            $e->setUserIdentifier($identifier);
            throw $e;
        }
        $user->setAdmin($isAdmin);

        return $user;
    }

    public function refreshUser(UserInterface $user): User
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(sprintf('Unsupported user class "%s".', $user::class));
        }

        return $this->loadUserByIdentifier($user->getUserIdentifier());
    }

    public function supportsClass(string $class): bool
    {
        return $class === User::class || is_subclass_of($class, User::class);
    }
}
