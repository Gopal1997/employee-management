<?php

namespace App\Enums;

/**
 * The fixed set of roles. The value is stored in roles.slug.
 */
enum RoleType: string
{
    case Admin = 'admin';
    case Hr = 'hr';
    case Manager = 'manager';
    case Employee = 'employee';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Hr => 'HR',
            self::Manager => 'Manager',
            self::Employee => 'Employee',
        };
    }
}
