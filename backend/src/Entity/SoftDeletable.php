<?php

namespace App\Entity;

/** Records that are hidden instead of removed, so request history stays intact. */
interface SoftDeletable
{
    public function isDeleted(): bool;
}
