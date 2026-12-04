<?php

namespace App\Entity;

use App\Repository\ApplicationRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ApplicationRepository::class)]
class Application implements SoftDeletable
{
    use SoftDeletes;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120, unique: true)]
    private string $name;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $url = null;

    #[ORM\Column]
    private bool $isActive = true;

    /** Environments this application exists in. Empty means all environments. */
    #[ORM\ManyToMany(targetEntity: Environment::class)]
    #[ORM\JoinTable(name: 'application_environment')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(onDelete: 'CASCADE')]
    private Collection $environments;

    public function __construct(string $name)
    {
        $this->name = trim($name);
        $this->environments = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = trim($name);
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): void
    {
        $this->description = $description !== null && trim($description) !== '' ? trim($description) : null;
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    public function setUrl(?string $url): void
    {
        $this->url = $url !== null && trim($url) !== '' ? trim($url) : null;
    }

    /** @return list<Environment> */
    public function getEnvironments(): array
    {
        return array_values($this->environments->toArray());
    }

    /** @param iterable<Environment> $environments */
    public function setEnvironments(iterable $environments): void
    {
        $this->environments->clear();
        foreach ($environments as $environment) {
            if (!$this->environments->contains($environment)) {
                $this->environments->add($environment);
            }
        }
    }

    /** True when no environments are chosen (all of them) or the given one is among them. */
    public function appliesTo(Environment $environment): bool
    {
        return $this->environments->isEmpty() || $this->environments->contains($environment);
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setActive(bool $isActive): void
    {
        $this->isActive = $isActive;
    }
}
