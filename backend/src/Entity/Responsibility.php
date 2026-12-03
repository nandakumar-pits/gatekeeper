<?php

namespace App\Entity;

use App\Repository\ResponsibilityRepository;
use Doctrine\ORM\Mapping as ORM;

/** The one person responsible for granting and revoking access to an application in an environment. */
#[ORM\Entity(repositoryClass: ResponsibilityRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_responsibility_env_app', columns: ['environment_id', 'application_id'])]
class Responsibility
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Environment $environment;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Application $application;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $user;

    public function __construct(Environment $environment, Application $application, User $user)
    {
        $this->environment = $environment;
        $this->application = $application;
        $this->user = $user;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEnvironment(): Environment
    {
        return $this->environment;
    }

    public function getApplication(): Application
    {
        return $this->application;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function setUser(User $user): void
    {
        $this->user = $user;
    }
}
