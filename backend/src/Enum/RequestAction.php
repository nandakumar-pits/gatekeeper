<?php

namespace App\Enum;

enum RequestAction: string
{
    case Created = 'created';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Closed = 'closed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
    case Reassigned = 'reassigned';
    case Reminded = 'reminded';
    case Deleted = 'deleted';
    case Edited = 'edited';
}
