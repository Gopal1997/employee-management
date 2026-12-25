<?php

namespace App\Enums;

enum LeaveStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    /**
     * Statuses that hold the dates (block overlapping requests).
     *
     * @return list<self>
     */
    public static function active(): array
    {
        return [self::Pending, self::Approved];
    }
}
