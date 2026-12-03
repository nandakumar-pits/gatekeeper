<?php

namespace App\Enum;

enum RequestStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Closed = 'closed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    /** Statuses that still need an action from someone. */
    public function isOpen(): bool
    {
        return $this === self::Pending || $this === self::Approved;
    }

    /** @return list<self> */
    public static function open(): array
    {
        return [self::Pending, self::Approved];
    }
}
