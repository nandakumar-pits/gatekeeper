<?php

namespace App\Controller;

use App\Entity\AccessRequest;
use App\Http\JsonBody;
use App\Http\Presenter;
use App\Repository\AccessRequestRepository;
use App\Repository\EnvironmentRepository;
use App\Repository\ResponsibilityRepository;
use App\Service\AccessRequestService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api')]
class RequestController extends ApiController
{
    public function __construct(
        private readonly AccessRequestService $service,
        private readonly AccessRequestRepository $requests,
        private readonly Presenter $presenter,
    ) {
    }

    /** Environment + application combinations someone can grant access to. */
    #[Route('/catalog', methods: ['GET'])]
    public function catalog(EnvironmentRepository $environments, ResponsibilityRepository $responsibilities): JsonResponse
    {
        $byEnv = [];
        foreach ($responsibilities->findAllWithRelations() as $r) {
            if (!$r->getEnvironment()->isActive() || !$r->getApplication()->isActive() || !$r->getApplication()->appliesTo($r->getEnvironment())) {
                continue;
            }
            $byEnv[$r->getEnvironment()->getId()][] = $this->presenter->application($r->getApplication()) + [
                'approver' => ['id' => $r->getUser()->getId(), 'name' => $r->getUser()->getName()],
            ];
        }

        $out = [];
        foreach ($environments->findAllOrdered() as $env) {
            if (!$env->isActive() || empty($byEnv[$env->getId()])) {
                continue;
            }
            $apps = $byEnv[$env->getId()];
            usort($apps, static fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));
            $out[] = $this->presenter->environment($env) + ['applications' => $apps];
        }

        return $this->json(['environments' => $out]);
    }

    #[Route('/requests', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $body = JsonBody::from($request);
        $created = $this->service->create(
            $this->currentUser(),
            $body->int('environmentId'),
            $body->int('applicationId'),
            $body->string('endDate', max: 10),
            $body->string('description', max: AccessRequestService::MAX_DESCRIPTION),
        );

        return $this->json(['request' => $this->presenter->request($created, $this->currentUser())], Response::HTTP_CREATED);
    }

    #[Route('/requests/mine', methods: ['GET'])]
    public function mine(): JsonResponse
    {
        return $this->json(['requests' => $this->presenter->requests($this->requests->findByRequester($this->currentUser()), $this->currentUser())]);
    }

    #[Route('/approvals', methods: ['GET'])]
    public function approvals(): JsonResponse
    {
        return $this->json(['requests' => $this->presenter->requests($this->requests->findByApprover($this->currentUser()), $this->currentUser())]);
    }

    #[Route('/requests/{id<\d+>}', methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        $request = $this->load($id);

        return $this->json(['request' => $this->presenter->request($request, $this->currentUser(), true)]);
    }

    #[Route('/requests/{id<\d+>}', methods: ['PUT'])]
    public function edit(int $id, Request $httpRequest): JsonResponse
    {
        $request = $this->load($id);
        $user = $this->currentUser();
        $body = JsonBody::from($httpRequest);
        $this->service->edit($request, $user, $body->string('endDate', max: 10), $body->string('description', max: AccessRequestService::MAX_DESCRIPTION));

        return $this->json(['request' => $this->presenter->request($request, $user, true)]);
    }

    #[Route('/requests/{id<\d+>}/comments', methods: ['POST'])]
    public function comment(int $id, Request $httpRequest): JsonResponse
    {
        $request = $this->load($id);
        $user = $this->currentUser();
        $this->service->comment($request, $user, JsonBody::from($httpRequest)->string('comment', max: AccessRequestService::MAX_COMMENT));

        return $this->json(['request' => $this->presenter->request($request, $user, true)], Response::HTTP_CREATED);
    }

    #[Route('/requests/{id<\d+>}/{action<approve|reject|close|cancel>}', methods: ['POST'])]
    public function act(int $id, string $action, Request $httpRequest): JsonResponse
    {
        $request = $this->load($id);
        $user = $this->currentUser();
        $note = JsonBody::from($httpRequest)->string('note', required: false, max: AccessRequestService::MAX_NOTE);

        match ($action) {
            'approve' => $this->service->approve($request, $user, $note),
            'reject' => $this->service->reject($request, $user, $note),
            'close' => $this->service->close($request, $user, $note),
            'cancel' => $this->service->cancel($request, $user),
        };

        return $this->json(['request' => $this->presenter->request($request, $user, true)]);
    }

    private function load(int $id): AccessRequest
    {
        $user = $this->currentUser();
        $request = $this->found($user->isAdmin() ? $this->requests->withDeleted(fn () => $this->requests->find($id)) : $this->requests->find($id), 'Request');
        if (!$this->service->canView($request, $this->currentUser())) {
            throw new AccessDeniedHttpException('You are not the requester or the responsible person for this request.');
        }

        return $request;
    }
}
