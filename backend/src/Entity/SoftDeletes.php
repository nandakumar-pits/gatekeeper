<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

trait SoftDeletes
{
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $deletedAt = null;

    public function isDeleted(): bool
    {
        return $this->deletedAt !== null;
    }

    public function getDeletedAt(): ?\DateTimeImmutable
    {
        return $this->deletedAt;
    }

    public function markDeleted(\DateTimeImmutable $at): void
    {
        $this->deletedAt = $at;
    }

    public function restore(): void
    {
        $this->deletedAt = null;
    }
}
