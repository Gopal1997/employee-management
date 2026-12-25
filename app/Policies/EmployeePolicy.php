<?php

namespace App\Policies;

use App\Enums\PermissionType;
use App\Enums\RoleType;
use App\Models\Employee;
use App\Models\User;
use App\Support\EmployeeScope;
use Illuminate\Auth\Access\Response;

/**
 * Record-level rules for employees.
 *
 * Permissions (managed by the Admin) decide WHAT a user may do; the scope below
 * is fixed and decides WHOSE records:
 * - Admin and HR: everyone,
 * - anyone else: themself and the employees who report to them (their team).
 * Admin and HR accounts can only be changed by an Admin, so nobody can take over
 * a more privileged account.
 */
class EmployeePolicy
{
    /** Roles a non-Admin may give to an employee (never Admin or HR: no privilege escalation). */
    private const NON_ADMIN_ASSIGNABLE = [RoleType::Employee, RoleType::Manager];

    /**
     * Everyone may open their own record; others need employees.view and scope.
     */
    public function view(User $actor, Employee $employee): bool
    {
        return $employee->user_id === $actor->id
            || ($actor->hasPermission(PermissionType::EmployeesView) && $this->inScope($actor, $employee));
    }

    public function update(User $actor, Employee $employee): bool
    {
        return $actor->hasPermission(PermissionType::EmployeesUpdate)
            && $this->mayManage($actor, $employee);
    }

    public function delete(User $actor, Employee $employee): Response
    {
        if (! $actor->hasPermission(PermissionType::EmployeesDelete) || ! $this->mayManage($actor, $employee)) {
            return Response::deny('You do not have permission to perform this action.');
        }

        return $employee->user_id === $actor->id
            ? Response::deny('You cannot delete your own employee record.')
            : Response::allow();
    }

    /**
     * Whoever may delete an employee may also bring them back.
     */
    public function restore(User $actor, Employee $employee): bool
    {
        return $actor->hasPermission(PermissionType::EmployeesDelete)
            && $this->mayManage($actor, $employee);
    }

    /**
     * Whose leave balances and attendance summary the actor may read (the route
     * middleware checks the permission): their own, their team's, or anyone for Admin/HR.
     */
    public function viewRecords(User $actor, Employee $employee): bool
    {
        return $this->inScope($actor, $employee);
    }

    /**
     * May the actor give this role to an employee? Admin: any role; others: Employee or Manager.
     */
    public function assignRole(User $actor, RoleType $role): bool
    {
        return $actor->hasRole(RoleType::Admin) || in_array($role, self::NON_ADMIN_ASSIGNABLE, true);
    }

    /**
     * Admin may manage anyone. Others only records in their scope that are not Admin or HR.
     */
    private function mayManage(User $actor, Employee $employee): bool
    {
        if ($actor->hasRole(RoleType::Admin)) {
            return true;
        }

        return $this->inScope($actor, $employee)
            && ! $employee->user->hasRole(RoleType::Admin, RoleType::Hr);
    }

    private function inScope(User $actor, Employee $employee): bool
    {
        return EmployeeScope::covers($actor, $employee);
    }
}
