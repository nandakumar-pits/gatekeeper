<?php

namespace App\Repository;

use App\Doctrine\SoftDeletedRequestFilter;
use App\Entity\AccessRequest;
use App\Entity\Application;
use App\Entity\Environment;
use App\Entity\User;
use App\Enum\RequestStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<AccessRequest> */
class AccessRequestRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AccessRequest::class);
    }

    private function baseQuery(): QueryBuilder
    {
        return $this->createQueryBuilder('r')
            ->addSelect('e', 'a', 'req', 'appr')
            ->join('r.environment', 'e')
            ->join('r.application', 'a')
            ->join('r.requester', 'req')
            ->join('r.approver', 'appr');
    }

    public function findOpenDuplicate(User $requester, Environment $environment, Application $application): ?AccessRequest
    {
        return $this->createQueryBuilder('r')
            ->where('r.requester = :u AND r.environment = :e AND r.application = :a')
            ->andWhere('r.status IN (:open)')
            ->setParameter('u', $requester)
            ->setParameter('e', $environment)
            ->setParameter('a', $application)
            ->setParameter('open', array_map(static fn (RequestStatus $s) => $s->value, RequestStatus::open()))
            ->setMaxResults(1)
            ->getQuery()->getOneOrNullResult();
    }

    /** @return list<AccessRequest> */
    public function findByRequester(User $user): array
    {
        return $this->baseQuery()
            ->where('r.requester = :u')
            ->setParameter('u', $user)
            ->orderBy('r.createdAt', 'DESC')
            ->getQuery()->getResult();
    }

    /** @return list<AccessRequest> */
    public function findByApprover(User $user): array
    {
        return $this->baseQuery()
            ->where('r.approver = :u')
            ->setParameter('u', $user)
            ->orderBy('r.createdAt', 'DESC')
            ->getQuery()->getResult();
    }

    /** @return list<AccessRequest> */
    public function findOpenFor(Environment $environment, Application $application): array
    {
        return $this->createQueryBuilder('r')
            ->where('r.environment = :e AND r.application = :a')
            ->andWhere('r.status IN (:open)')
            ->setParameter('e', $environment)
            ->setParameter('a', $application)
            ->setParameter('open', array_map(static fn (RequestStatus $s) => $s->value, RequestStatus::open()))
            ->getQuery()->getResult();
    }

    /**
     * Open (pending or approved) requests per environment + application.
     *
     * @return list<array{environmentId: int, applicationId: int, count: int}>
     */
    public function countOpenByCombination(): array
    {
        $rows = $this->createQueryBuilder('r')
            ->select('IDENTITY(r.environment) AS environmentId', 'IDENTITY(r.application) AS applicationId', 'COUNT(r.id) AS count')
            ->where('r.status IN (:open)')
            ->setParameter('open', array_map(static fn (RequestStatus $s) => $s->value, RequestStatus::open()))
            ->groupBy('r.environment', 'r.application')
            ->getQuery()->getArrayResult();

        return array_map(static fn (array $row): array => [
            'environmentId' => (int) $row['environmentId'],
            'applicationId' => (int) $row['applicationId'],
            'count' => (int) $row['count'],
        ], $rows);
    }

    /** Pending requests whose end date has passed before anyone decided them. @return list<AccessRequest> */
    public function findPendingPastEnd(\DateTimeImmutable $today): array
    {
        return $this->baseQuery()
            ->where('r.status = :pending')
            ->andWhere('r.endDate < :today')
            ->setParameter('pending', RequestStatus::Pending->value)
            ->setParameter('today', $today->setTime(0, 0), Types::DATE_IMMUTABLE)
            ->getQuery()->getResult();
    }

    /**
     * Approved requests past their end date that did not get a reminder today.
     *
     * @return list<AccessRequest>
     */
    public function findOverdueToRemind(\DateTimeImmutable $today): array
    {
        $startOfDay = $today->setTime(0, 0);

        return $this->baseQuery()
            ->where('r.status = :approved')
            ->andWhere('r.endDate < :today')
            ->andWhere('r.lastReminderAt IS NULL OR r.lastReminderAt < :startOfDay')
            ->setParameter('approved', RequestStatus::Approved->value)
            ->setParameter('today', $startOfDay, Types::DATE_IMMUTABLE)
            ->setParameter('startOfDay', $startOfDay, Types::DATETIME_IMMUTABLE)
            ->orderBy('appr.id', 'ASC')
            ->addOrderBy('r.endDate', 'ASC')
            ->getQuery()->getResult();
    }

    /** Pending or approved requests for an environment, application or user. */
    public function countOpenReferencing(string $field, object $entity): int
    {
        if (!\in_array($field, ['environment', 'application', 'requester', 'approver'], true)) {
            throw new \InvalidArgumentException('Unknown field '.$field);
        }

        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.'.$field.' = :x')
            ->andWhere('r.status IN (:open)')
            ->setParameter('x', $entity)
            ->setParameter('open', array_map(static fn (RequestStatus $s) => $s->value, RequestStatus::open()))
            ->getQuery()->getSingleScalarResult();
    }

    /** Runs $fn with soft-deleted requests visible. */
    public function withDeleted(callable $fn): mixed
    {
        $filters = $this->getEntityManager()->getFilters();
        $wasEnabled = $filters->isEnabled(SoftDeletedRequestFilter::NAME);
        if ($wasEnabled) {
            $filters->disable(SoftDeletedRequestFilter::NAME);
        }
        try {
            return $fn();
        } finally {
            if ($wasEnabled) {
                $filters->enable(SoftDeletedRequestFilter::NAME);
            }
        }
    }

    public function countReferencing(string $field, object $entity): int
    {
        if (!\in_array($field, ['environment', 'application', 'requester', 'approver'], true)) {
            throw new \InvalidArgumentException('Unknown field '.$field);
        }

        return $this->count([$field => $entity]);
    }

    /**
     * @param array{environment?: ?int, application?: ?int, user?: ?int, approver?: ?int, status?: ?string, includeDeleted?: bool, overdue?: bool, from?: ?\DateTimeImmutable, to?: ?\DateTimeImmutable, q?: ?string} $filters
     *
     * @return array{items: list<AccessRequest>, total: int}
     */
    public function search(array $filters, \DateTimeImmutable $today, int $page = 1, ?int $perPage = 25): array
    {
        if (!empty($filters['includeDeleted'])) {
            return $this->withDeleted(fn () => $this->search([...$filters, 'includeDeleted' => false], $today, $page, $perPage));
        }

        $qb = $this->baseQuery()->orderBy('r.createdAt', 'DESC')->addOrderBy('r.id', 'DESC');

        if (!empty($filters['environment'])) {
            $qb->andWhere('e.id = :env')->setParameter('env', $filters['environment']);
        }
        if (!empty($filters['application'])) {
            $qb->andWhere('a.id = :app')->setParameter('app', $filters['application']);
        }
        if (!empty($filters['user'])) {
            $qb->andWhere('req.id = :user')->setParameter('user', $filters['user']);
        }
        if (!empty($filters['approver'])) {
            $qb->andWhere('appr.id = :approver')->setParameter('approver', $filters['approver']);
        }
        if (!empty($filters['status'])) {
            if ($filters['status'] === 'overdue') {
                $qb->andWhere('r.status = :approved AND r.endDate < :today')
                    ->setParameter('approved', RequestStatus::Approved->value)
                    ->setParameter('today', $today->setTime(0, 0), Types::DATE_IMMUTABLE);
            } elseif (($status = RequestStatus::tryFrom($filters['status'])) !== null) {
                $qb->andWhere('r.status = :status')->setParameter('status', $status->value);
            }
        }
        if (!empty($filters['from'])) {
            $qb->andWhere('r.createdAt >= :from')->setParameter('from', $filters['from']->setTime(0, 0), Types::DATETIME_IMMUTABLE);
        }
        if (!empty($filters['to'])) {
            $qb->andWhere('r.createdAt < :to')->setParameter('to', $filters['to']->setTime(0, 0)->modify('+1 day'), Types::DATETIME_IMMUTABLE);
        }
        if (!empty($filters['q'])) {
            $qb->andWhere('LOWER(r.description) LIKE :q OR LOWER(req.name) LIKE :q OR LOWER(req.email) LIKE :q')
                ->setParameter('q', '%'.mb_strtolower($filters['q']).'%');
        }

        if ($perPage === null) {
            $items = $qb->getQuery()->getResult();

            return ['items' => $items, 'total' => \count($items)];
        }

        $qb->setFirstResult(max(0, ($page - 1) * $perPage))->setMaxResults($perPage);
        $paginator = new Paginator($qb->getQuery(), fetchJoinCollection: false);

        return ['items' => iterator_to_array($paginator->getIterator(), false), 'total' => \count($paginator)];
    }
}
