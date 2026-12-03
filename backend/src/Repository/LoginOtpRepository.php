<?php

namespace App\Repository;

use App\Entity\LoginOtp;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<LoginOtp> */
class LoginOtpRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LoginOtp::class);
    }

    public function findLatestUnconsumed(string $email): ?LoginOtp
    {
        return $this->createQueryBuilder('o')
            ->where('o.email = :email')
            ->andWhere('o.consumedAt IS NULL')
            ->setParameter('email', $email)
            ->orderBy('o.id', 'DESC')
            ->setMaxResults(1)
            ->getQuery()->getOneOrNullResult();
    }

    /** Marks every unused code of this email as used, so only the newest code works. */
    public function invalidateAll(string $email, \DateTimeImmutable $now): void
    {
        $this->createQueryBuilder('o')
            ->update()
            ->set('o.consumedAt', ':now')
            ->where('o.email = :email')
            ->andWhere('o.consumedAt IS NULL')
            ->setParameter('now', $now)
            ->setParameter('email', $email)
            ->getQuery()->execute();
    }

    public function deleteExpiredBefore(\DateTimeImmutable $before): int
    {
        return $this->createQueryBuilder('o')
            ->delete()
            ->where('o.expiresAt < :before')
            ->setParameter('before', $before)
            ->getQuery()->execute();
    }
}
