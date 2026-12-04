<?php

namespace App\Repository;

use App\Entity\Environment;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Environment> */
class EnvironmentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Environment::class);
    }

    /** @return list<Environment> */
    public function findAllOrdered(): array
    {
        return $this->createQueryBuilder('e')->where('e.deletedAt IS NULL')->orderBy('e.sortOrder', 'ASC')->addOrderBy('e.name', 'ASC')->getQuery()->getResult();
    }
}
