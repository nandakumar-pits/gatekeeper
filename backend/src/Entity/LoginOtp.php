<?php

namespace App\Entity;

use App\Repository\LoginOtpRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: LoginOtpRepository::class)]
#[ORM\Index(name: 'idx_login_otp_email', columns: ['email'])]
class LoginOtp
{
    public const MAX_ATTEMPTS = 5;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    private string $email;

    #[ORM\Column(length: 128)]
    private string $codeHash;

    #[ORM\Column]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column]
    private int $attempts = 0;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $consumedAt = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(string $email, string $codeHash, \DateTimeImmutable $createdAt, \DateTimeImmutable $expiresAt)
    {
        $this->email = $email;
        $this->codeHash = $codeHash;
        $this->createdAt = $createdAt;
        $this->expiresAt = $expiresAt;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getCodeHash(): string
    {
        return $this->codeHash;
    }

    public function isUsable(\DateTimeImmutable $now): bool
    {
        return $this->consumedAt === null && $this->expiresAt > $now && $this->attempts < self::MAX_ATTEMPTS;
    }

    public function registerAttempt(): void
    {
        ++$this->attempts;
    }

    public function consume(\DateTimeImmutable $now): void
    {
        $this->consumedAt = $now;
    }
}
