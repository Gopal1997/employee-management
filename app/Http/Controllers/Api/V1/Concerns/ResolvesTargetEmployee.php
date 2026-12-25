<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Exceptions\BusinessException;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Whose records?" for endpoints that default to the caller: no employee_id means
 * the caller's own profile; another employee needs to be in the caller's scope (403).
 */
trait ResolvesTargetEmployee
{
    private function targetEmployee(User $actor, ?int $employeeId): Employee
    {
        if ($employeeId === null) {
            return $actor->employee
                ?? throw new BusinessException('You have no employee profile; pass employee_id.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $employee = Employee::findOrFail($employeeId);
        Gate::forUser($actor)->authorize('viewRecords', $employee);

        return $employee;
    }
}
