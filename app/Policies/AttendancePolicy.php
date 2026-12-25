<?php

namespace App\Policies;

use App\Enums\RoleType;
use App\Models\Attendance;
use App\Models\User;
use App\Support\EmployeeScope;
use Illuminate\Auth\Access\Response;

/**
 * Record-level rules for attendance (the route middleware checks the permission).
 */
class AttendancePolicy
{
    public function view(User $actor, Attendance $attendance): bool
    {
        return EmployeeScope::covers($actor, $attendance->employee);
    }

    /**
     * Corrections: records in scope, never one's own; only an Admin may correct
     * an Admin's or HR user's attendance.
     */
    public function update(User $actor, Attendance $attendance): Response
    {
        $employee = $attendance->employee;

        if ($employee->user_id === $actor->id) {
            return Response::deny('You cannot correct your own attendance.');
        }

        $allowed = EmployeeScope::covers($actor, $employee)
            && ($actor->hasRole(RoleType::Admin) || ! $employee->user->hasRole(RoleType::Admin, RoleType::Hr));

        return $allowed ? Response::allow() : Response::deny('You do not have permission to perform this action.');
    }
}
