<?php

namespace App\Controller\Admin;

use App\Controller\ApiController;
use App\Entity\User;
use App\Http\JsonBody;
use App\Http\Presenter;
use App\Repository\AccessRequestRepository;
use App\Repository\ApplicationRepository;
use App\Repository\EnvironmentRepository;
use App\Repository\ResponsibilityRepository;
use App\Repository\UserRepository;
use App\Service\AccessRequestService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/** The environment × application matrix of responsible people. */
#[Route('/api/admin/responsibilities')]
class ResponsibilityAdminController extends ApiController
{
    #[Route('', methods: ['GET'])]
    public function matrix(
        EnvironmentRepository $environments,
        ApplicationRepository $applications,
        ResponsibilityRepository $responsibilities,
        UserRepository $users,
        AccessRequestRepository $requests,
        Presenter $presenter,
    ): JsonResponse {
        $assignments = [];
        foreach ($responsibilities->findAllWithRelations() as $r) {
            $assignments[] = [
                'environmentId' => $r->getEnvironment()->getId(),
                'applicationId' => $r->getApplication()->getId(),
                'user' => $presenter->user($r->getUser()),
            ];
        }

        return $this->json([
            'environments' => array_map($presenter->environment(...), $environments->findAllOrdered()),
            'applications' => array_map($presenter->application(...), $applications->findAllOrdered()),
            'users' => array_map($presenter->user(...), $users->findAllOrdered()),
            'assignments' => $assignments,
            'openRequests' => $requests->countOpenByCombination(),
        ]);
    }

    /** {environmentId, applicationId, userId|null}: null removes the responsible person. */
    #[Route('', methods: ['PUT'])]
    public function assign(Request $request, UserRepository $users, AccessRequestService $service, Presenter $presenter): JsonResponse
    {
        $body = JsonBody::from($request);
        $userId = $body->int('userId', false);
        /** @var User|null $user */
        $user = $userId !== null ? $this->found($users->find($userId), 'User') : null;

        $responsibility = $service->assignResponsibility($body->int('environmentId'), $body->int('applicationId'), $user, $this->currentUser());

        return $this->json(['user' => $presenter->user($responsibility?->getUser())]);
    }
}
