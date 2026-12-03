<?php

namespace App\Entity;

use App\Enum\RequestAction;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Audit trail entry for an access request. */
#[ORM\Entity]
class AccessRequestEvent
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'events')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private AccessRequest $request;

    /** Null when the system did it (the daily cron). */
    #[ORM\ManyToOne]
    private ?User $actor;

    #[ORM\Column(length: 20, enumType: RequestAction::class)]
    private RequestAction $action;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(AccessRequest $request, ?User $actor, RequestAction $action, ?string $note, \DateTimeImmutable $createdAt)
    {
        $this->request = $request;
        $this->actor = $actor;
        $this->action = $action;
        $this->note = $note;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRequest(): AccessRequest
    {
        return $this->request;
    }

    public function getActor(): ?User
    {
        return $this->actor;
    }

    public function getAction(): RequestAction
    {
        return $this->action;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
