<?php

namespace App\Controller\Admin;

use App\Controller\ApiController;
use App\Entity\User;
use App\Http\JsonBody;
use App\Http\Presenter;
use App\Repository\AccessRequestRepository;
use App\Repository\ResponsibilityRepository;
use App\Repository\UserRepository;
use App\Service\AdminEmails;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/admin/users')]
class UserAdminController extends ApiController
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $em,
        private readonly Presenter $presenter,
        private readonly AdminEmails $adminEmails,
    ) {
    }

    #[Route('', methods: ['GET'])]
    public function list(): JsonResponse
    {
        return $this->json(['users' => array_map(
            fn (User $u) => $this->presenter->user($u) + ['isAdmin' => $this->adminEmails->isAdmin($u->getEmail()), 'createdAt' => $u->getCreatedAt()->format(\DATE_ATOM)],
            $this->users->findAllOrdered(),
        )]);
    }

    #[Route('', methods: ['POST'])]
    public function create(Request $request, ClockInterface $clock): JsonResponse
    {
        $body = JsonBody::from($request);
        $email = $this->validEmail($body->string('email', max: 180));
        if ($this->users->findOneByEmail($email) !== null) {
            throw new ConflictHttpException('A user with this email already exists.');
        }
        $user = new User($email, $body->string('name', max: 120), $clock->now());
        $user->setActive($body->bool('isActive', true));
        $this->em->persist($user);
        $this->em->flush();

        return $this->json(['user' => $this->presenter->user($user)], Response::HTTP_CREATED);
    }

    #[Route('/{id<\d+>}', methods: ['PUT'])]
    public function update(int $id, Request $request): JsonResponse
    {
        $user = $this->found($this->users->find($id), 'User');
        $body = JsonBody::from($request);

        if ($body->has('email')) {
            $email = $this->validEmail($body->string('email', max: 180));
            $other = $this->users->findOneByEmail($email);
            if ($other !== null && $other !== $user) {
                throw new ConflictHttpException('A user with this email already exists.');
            }
            $user->setEmail($email);
        }
        if ($body->has('name')) {
            $user->setName($body->string('name', max: 120));
        }
        if ($body->has('isActive')) {
            $user->setActive($body->bool('isActive', $user->isActive()));
        }
        $this->em->flush();

        return $this->json(['user' => $this->presenter->user($user)]);
    }

    /** Only users without any history can be deleted; deactivate the others. */
    #[Route('/{id<\d+>}', methods: ['DELETE'])]
    public function delete(int $id, AccessRequestRepository $requests, ResponsibilityRepository $responsibilities): JsonResponse
    {
        $user = $this->found($this->users->find($id), 'User');
        if ($user === $this->currentUser()) {
            throw new ConflictHttpException('You cannot delete yourself.');
        }
        if ($requests->countReferencing('requester', $user) > 0 || $requests->countReferencing('approver', $user) > 0 || $responsibilities->countForUser($user) > 0) {
            throw new ConflictHttpException('This user has requests or responsibilities. Deactivate the user instead, so the history stays.');
        }
        $this->em->remove($user);
        $this->em->flush();

        return $this->json(['ok' => true]);
    }

    private function validEmail(string $email): string
    {
        $email = User::normalizeEmail($email);
        if (!filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            throw new UnprocessableEntityHttpException('Enter a valid email address.');
        }

        return $email;
    }
}
