<?php

namespace App\Support;

/**
 * Builds the human-readable employee code from the database id: 7 → EMP-0007.
 * Using the id makes codes unique without extra queries or race conditions.
 */
class EmployeeCodeGenerator
{
    public const PREFIX = 'EMP-';

    public static function fromId(int $id): string
    {
        return self::PREFIX.str_pad((string) $id, 4, '0', STR_PAD_LEFT);
    }
}
