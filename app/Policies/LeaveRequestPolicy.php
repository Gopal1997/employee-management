<?php

namespace App\Policies;

use App\Enums\PermissionType;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Support\EmployeeScope;
use Illuminate\Auth\Access\Response;

/**
 * Record-level rules for leave requests (the route middleware checks the permission).
 * Scope: Admin and HR everyone; anyone else themself and their direct reports.
 */
class LeaveRequestPolicy
{
    public function view(User $actor, LeaveRequest $request): bool
    {
        return EmployeeScope::covers($actor, $request->employee);
    }

    /**
     * Admin and HR may review anyone's request, a Manager only their direct reports',
     * and nobody their own.
     */
    public function review(User $actor, LeaveRequest $request): Response
    {
        if ($request->employee->user_id === $actor->id) {
            return Response::deny('You cannot approve or reject your own leave request.');
        }

        $allowed = $actor->hasPermission(PermissionType::LeaveRequestsReview)
            && (EmployeeScope::seesEveryone($actor) || EmployeeScope::isManagerOf($actor, $request->employee));

        return $allowed
            ? Response::allow()
            : Response::deny('You can only review leave requests of your own team.');
    }

    /**
     * Only the person who applied may cancel.
     */
    public function cancel(User $actor, LeaveRequest $request): Response
    {
        return $request->employee->user_id === $actor->id
            ? Response::allow()
            : Response::deny('You can only cancel your own leave requests.');
    }
}
