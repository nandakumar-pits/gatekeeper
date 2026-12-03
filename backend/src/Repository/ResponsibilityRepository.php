<?php

namespace App\Repository;

use App\Entity\Application;
use App\Entity\Environment;
use App\Entity\Responsibility;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Responsibility> */
class ResponsibilityRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Responsibility::class);
    }

    public function findOneFor(Environment $environment, Application $application): ?Responsibility
    {
        return $this->findOneBy(['environment' => $environment, 'application' => $application]);
    }

    /** @return list<Responsibility> */
    public function findAllWithRelations(): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('e', 'a', 'u')
            ->join('r.environment', 'e')
            ->join('r.application', 'a')
            ->join('r.user', 'u')
            ->getQuery()->getResult();
    }

    public function countForUser(User $user): int
    {
        return (int) $this->count(['user' => $user]);
    }
}
