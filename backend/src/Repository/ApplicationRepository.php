<?php

namespace App\Repository;

use App\Entity\Application;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Application> */
class ApplicationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Application::class);
    }

    /** @return list<Application> */
    public function findAllOrdered(): array
    {
        return $this->createQueryBuilder('a')->where('a.deletedAt IS NULL')->orderBy('a.name', 'ASC')->getQuery()->getResult();
    }
}
