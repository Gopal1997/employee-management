<?php

namespace App\Support;

use App\Enums\RoleType;
use App\Models\Employee;
use App\Models\User;

/**
 * WHOSE records a user may see or act on, shared by employees, leave and attendance.
 *
 * - Admin and HR: everyone.
 * - Anyone else (e.g. a Manager): themself and the employees who report to them.
 *
 * Permissions decide WHAT a user may do; this scope is fixed in code.
 */
class EmployeeScope
{
    public static function seesEveryone(User $user): bool
    {
        return $user->hasRole(RoleType::Admin, RoleType::Hr);
    }

    /**
     * The id used to limit lists to "self + direct reports", or null for everyone.
     * -1 matches nobody: a user without an employee profile has no team.
     */
    public static function teamOf(User $user): ?int
    {
        return self::seesEveryone($user) ? null : ($user->employee?->id ?? -1);
    }

    public static function covers(User $user, Employee $employee): bool
    {
        if (self::seesEveryone($user)) {
            return true;
        }

        $own = $user->employee;

        return $own !== null && ($employee->id === $own->id || $employee->manager_id === $own->id);
    }

    /**
     * True when the employee reports directly to the user.
     */
    public static function isManagerOf(User $user, Employee $employee): bool
    {
        return $user->employee !== null && $employee->manager_id === $user->employee->id;
    }
}
