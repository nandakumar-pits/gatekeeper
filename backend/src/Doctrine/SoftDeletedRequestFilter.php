<?php

namespace App\Doctrine;

use App\Entity\AccessRequest;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Filter\SQLFilter;

/** Hides soft-deleted access requests from every query, unless the filter is switched off. */
class SoftDeletedRequestFilter extends SQLFilter
{
    public const NAME = 'soft_deleted_request';

    public function addFilterConstraint(ClassMetadata $targetEntity, string $targetTableAlias): string
    {
        if ($targetEntity->getName() !== AccessRequest::class) {
            return '';
        }

        return sprintf('%s.deleted_at IS NULL', $targetTableAlias);
    }
}
