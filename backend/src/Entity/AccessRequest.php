<?php

namespace App\Entity;

use App\Enum\RequestStatus;
use App\Repository\AccessRequestRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: AccessRequestRepository::class)]
#[ORM\Index(name: 'idx_access_request_status_end', columns: ['status', 'end_date'])]
class AccessRequest
{
    use SoftDeletes;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $requester;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Environment $environment;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Application $application;

    /** Responsible person at the time of the request (moved when the admin reassigns the responsibility). */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $approver;

    #[ORM\Column(type: Types::TEXT)]
    private string $description;

    /** Last day the access is needed. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $endDate;

    #[ORM\Column(length: 16, enumType: RequestStatus::class)]
    private RequestStatus $status = RequestStatus::Pending;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $decisionNote = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $decidedAt = null;

    #[ORM\ManyToOne]
    private ?User $decidedBy = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $closeNote = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $closedAt = null;

    #[ORM\ManyToOne]
    private ?User $closedBy = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastReminderAt = null;

    #[ORM\Column]
    private int $reminderCount = 0;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    /** @var Collection<int, AccessRequestEvent> */
    #[ORM\OneToMany(targetEntity: AccessRequestEvent::class, mappedBy: 'request', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['createdAt' => 'ASC', 'id' => 'ASC'])]
    private Collection $events;

    /** @var Collection<int, RequestComment> */
    #[ORM\OneToMany(targetEntity: RequestComment::class, mappedBy: 'request', cascade: ['persist'])]
    #[ORM\OrderBy(['createdAt' => 'ASC', 'id' => 'ASC'])]
    private Collection $comments;

    public function __construct(
        User $requester,
        Environment $environment,
        Application $application,
        User $approver,
        string $description,
        \DateTimeImmutable $endDate,
        \DateTimeImmutable $now,
    ) {
        $this->requester = $requester;
        $this->environment = $environment;
        $this->application = $application;
        $this->approver = $approver;
        $this->description = trim($description);
        $this->endDate = $endDate->setTime(0, 0);
        $this->createdAt = $now;
        $this->updatedAt = $now;
        $this->events = new ArrayCollection();
        $this->comments = new ArrayCollection();
    }

    #[ORM\ManyToOne]
    private ?User $deletedBy = null;

    public function getDeletedBy(): ?User
    {
        return $this->deletedBy;
    }

    public function softDelete(User $by, \DateTimeImmutable $at): void
    {
        $this->deletedBy = $by;
        $this->markDeleted($at);
        $this->updatedAt = $at;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRequester(): User
    {
        return $this->requester;
    }

    public function getEnvironment(): Environment
    {
        return $this->environment;
    }

    public function getApplication(): Application
    {
        return $this->application;
    }

    public function getApprover(): User
    {
        return $this->approver;
    }

    public function setApprover(User $approver): void
    {
        $this->approver = $approver;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getEndDate(): \DateTimeImmutable
    {
        return $this->endDate;
    }

    public function getStatus(): RequestStatus
    {
        return $this->status;
    }

    /** Approved access whose end date has passed and that has not been closed yet. */
    public function edit(string $description, \DateTimeImmutable $endDate, \DateTimeImmutable $now): void
    {
        $this->description = $description;
        $this->endDate = $endDate;
        $this->updatedAt = $now;
    }

    public function isOverdue(\DateTimeImmutable $today): bool
    {
        return $this->status === RequestStatus::Approved && $this->endDate < $today->setTime(0, 0);
    }

    public function decide(RequestStatus $status, User $by, ?string $note, \DateTimeImmutable $now): void
    {
        $this->status = $status;
        $this->decidedBy = $by;
        $this->decisionNote = $note;
        $this->decidedAt = $now;
        $this->updatedAt = $now;
    }

    public function close(User $by, ?string $note, \DateTimeImmutable $now): void
    {
        $this->status = RequestStatus::Closed;
        $this->closedBy = $by;
        $this->closeNote = $note;
        $this->closedAt = $now;
        $this->updatedAt = $now;
    }

    public function markStatus(RequestStatus $status, \DateTimeImmutable $now): void
    {
        $this->status = $status;
        $this->updatedAt = $now;
    }

    public function getDecisionNote(): ?string
    {
        return $this->decisionNote;
    }

    public function getDecidedAt(): ?\DateTimeImmutable
    {
        return $this->decidedAt;
    }

    public function getDecidedBy(): ?User
    {
        return $this->decidedBy;
    }

    public function getCloseNote(): ?string
    {
        return $this->closeNote;
    }

    public function getClosedAt(): ?\DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function getClosedBy(): ?User
    {
        return $this->closedBy;
    }

    public function getLastReminderAt(): ?\DateTimeImmutable
    {
        return $this->lastReminderAt;
    }

    public function getReminderCount(): int
    {
        return $this->reminderCount;
    }

    public function markReminded(\DateTimeImmutable $now): void
    {
        $this->lastReminderAt = $now;
        ++$this->reminderCount;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /** @return Collection<int, AccessRequestEvent> */
    public function getEvents(): Collection
    {
        return $this->events;
    }

    public function addEvent(AccessRequestEvent $event): void
    {
        $this->events->add($event);
    }

    /** @return Collection<int, RequestComment> */
    public function getComments(): Collection
    {
        return $this->comments;
    }

    public function addComment(RequestComment $comment): void
    {
        $this->comments->add($comment);
    }
}
