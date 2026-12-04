<?php

namespace App\Controller\Admin;

use App\Controller\ApiController;
use App\Entity\Application;
use App\Entity\Environment;
use App\Entity\Responsibility;
use App\Entity\SoftDeletable;
use App\Http\JsonBody;
use App\Http\Presenter;
use App\Repository\AccessRequestRepository;
use App\Repository\ApplicationRepository;
use App\Repository\EnvironmentRepository;
use App\Repository\ResponsibilityRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Routing\Attribute\Route;

/** Environments (local, uat, preview, production…) and applications (GitHub, phpMyAdmin…). */
#[Route('/api/admin')]
class CatalogAdminController extends ApiController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Presenter $presenter,
        private readonly EnvironmentRepository $environments,
        private readonly ApplicationRepository $applications,
        private readonly AccessRequestRepository $requests,
        private readonly ResponsibilityRepository $responsibilities,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('/environments', methods: ['GET'])]
    public function environments(): JsonResponse
    {
        return $this->json(['environments' => array_map($this->presenter->environment(...), $this->environments->findAllOrdered())]);
    }

    #[Route('/environments', methods: ['POST'])]
    public function createEnvironment(Request $request): JsonResponse
    {
        $body = JsonBody::from($request);
        $name = $body->string('name', max: 64);
        $existing = $this->environments->findOneBy(['name' => $name]);
        $this->assertUnique($existing, null, 'environment', allowDeleted: true);
        $env = $existing ?? new Environment($name);
        $env->restore();
        $env->setSortOrder($body->int('sortOrder', false) ?? 0);
        $env->setActive($body->bool('isActive', true));
        $this->em->persist($env);
        $this->em->flush();

        return $this->json(['environment' => $this->presenter->environment($env)], Response::HTTP_CREATED);
    }

    #[Route('/environments/{id<\d+>}', methods: ['PUT'])]
    public function updateEnvironment(int $id, Request $request): JsonResponse
    {
        $env = $this->found($this->environments->find($id), 'Environment');
        $body = JsonBody::from($request);
        if ($body->has('name')) {
            $name = $body->string('name', max: 64);
            $this->assertUnique($this->environments->findOneBy(['name' => $name]), $env, 'environment');
            $env->setName($name);
        }
        if ($body->has('sortOrder')) {
            $env->setSortOrder($body->int('sortOrder'));
        }
        if ($body->has('isActive')) {
            $env->setActive($body->bool('isActive', $env->isActive()));
        }
        $this->em->flush();

        return $this->json(['environment' => $this->presenter->environment($env)]);
    }

    #[Route('/environments/{id<\d+>}', methods: ['DELETE'])]
    public function deleteEnvironment(int $id): JsonResponse
    {
        $env = $this->found($this->environments->find($id), 'Environment');
        if ($this->requests->countOpenReferencing('environment', $env) > 0) {
            throw new ConflictHttpException('This environment has open requests. Close or cancel them first.');
        }
        foreach ($this->applications->findAll() as $app) {
            $envs = $app->getEnvironments();
            if (\in_array($env, $envs, true)) {
                if (\count($envs) === 1) {
                    throw new ConflictHttpException(sprintf('%s is only available on this environment. Change its environments first.', $app->getName()));
                }
                $app->setEnvironments(array_filter($envs, static fn (Environment $e) => $e !== $env));
            }
        }
        $this->em->createQuery('DELETE FROM '.Responsibility::class.' r WHERE r.environment = :x')->setParameter('x', $env)->execute();
        $env->setActive(false);
        $env->markDeleted($this->clock->now());
        $this->em->flush();

        return $this->json(['ok' => true]);
    }

    #[Route('/applications', methods: ['GET'])]
    public function applications(): JsonResponse
    {
        return $this->json(['applications' => array_map($this->presenter->application(...), $this->applications->findAllOrdered())]);
    }

    #[Route('/applications', methods: ['POST'])]
    public function createApplication(Request $request): JsonResponse
    {
        $body = JsonBody::from($request);
        $name = $body->string('name', max: 120);
        $existing = $this->applications->findOneBy(['name' => $name]);
        $this->assertUnique($existing, null, 'application', allowDeleted: true);
        $app = $existing ?? new Application($name);
        $app->restore();
        $app->setDescription($body->string('description', false, 2000));
        $app->setUrl($body->string('url', false, 255));
        $app->setActive($body->bool('isActive', true));
        $app->setEnvironments($this->chosenEnvironments($body));
        $this->em->persist($app);
        $this->em->flush();

        return $this->json(['application' => $this->presenter->application($app)], Response::HTTP_CREATED);
    }

    #[Route('/applications/{id<\d+>}', methods: ['PUT'])]
    public function updateApplication(int $id, Request $request): JsonResponse
    {
        $app = $this->found($this->applications->find($id), 'Application');
        $body = JsonBody::from($request);
        if ($body->has('name')) {
            $name = $body->string('name', max: 120);
            $this->assertUnique($this->applications->findOneBy(['name' => $name]), $app, 'application');
            $app->setName($name);
        }
        if ($body->has('description')) {
            $app->setDescription($body->string('description', false, 2000));
        }
        if ($body->has('url')) {
            $app->setUrl($body->string('url', false, 255));
        }
        if ($body->has('isActive')) {
            $app->setActive($body->bool('isActive', $app->isActive()));
        }
        if ($body->has('environmentIds')) {
            $app->setEnvironments($this->chosenEnvironments($body));
            $this->dropResponsibilitiesOutside($app);
        }
        $this->em->flush();

        return $this->json(['application' => $this->presenter->application($app)]);
    }

    #[Route('/applications/{id<\d+>}', methods: ['DELETE'])]
    public function deleteApplication(int $id): JsonResponse
    {
        $app = $this->found($this->applications->find($id), 'Application');
        if ($this->requests->countOpenReferencing('application', $app) > 0) {
            throw new ConflictHttpException('This application has open requests. Close or cancel them first.');
        }
        $this->em->createQuery('DELETE FROM '.Responsibility::class.' r WHERE r.application = :x')->setParameter('x', $app)->execute();
        $app->setActive(false);
        $app->markDeleted($this->clock->now());
        $this->em->flush();

        return $this->json(['ok' => true]);
    }

    /**
     * The environments picked for an application. An empty list means all environments.
     *
     * @return list<Environment>
     */
    private function chosenEnvironments(JsonBody $body): array
    {
        $ids = array_values(array_unique($body->intList('environmentIds')));
        $found = $ids === [] ? [] : $this->environments->findBy(['id' => $ids]);
        if (\count($found) !== \count($ids)) {
            throw new UnprocessableEntityHttpException('Unknown environment.');
        }

        return $found;
    }

    /** Responsible people for environments the application no longer belongs to are removed, unless requests are open. */
    private function dropResponsibilitiesOutside(Application $app): void
    {
        $outside = [];
        foreach ($this->responsibilities->findBy(['application' => $app]) as $responsibility) {
            if ($app->appliesTo($responsibility->getEnvironment())) {
                continue;
            }
            if ($this->requests->findOpenFor($responsibility->getEnvironment(), $app) !== []) {
                throw new ConflictHttpException(sprintf('There are open requests for %s on %s. Close them or keep that environment.', $app->getName(), $responsibility->getEnvironment()->getName()));
            }
            $outside[] = $responsibility;
        }
        foreach ($outside as $responsibility) {
            $this->em->remove($responsibility);
        }
    }

    private function assertUnique(?object $existing, ?object $self, string $what, bool $allowDeleted = false): void
    {
        if ($allowDeleted && $existing instanceof SoftDeletable && $existing->isDeleted()) {
            return;
        }
        if ($existing !== null && $existing !== $self) {
            throw new ConflictHttpException(sprintf('An %s with this name already exists.', $what));
        }
    }
}
