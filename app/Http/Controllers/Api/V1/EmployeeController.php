<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Employee\IndexEmployeeRequest;
use App\Http\Requests\Employee\StoreEmployeeRequest;
use App\Http\Requests\Employee\UpdateEmployeeRequest;
use App\Http\Resources\BaseResourceCollection;
use App\Http\Resources\EmployeeResource;
use App\Models\Employee;
use App\Repositories\Eloquent\EloquentEmployeeRepository;
use App\Services\EmployeeService;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

#[Group('Employees', weight: 3)]
class EmployeeController extends Controller
{
    public function __construct(
        private readonly EmployeeService $employeeService,
    ) {}

    /**
     * List employees
     *
     * Paginated, with search, filters and sorting. Admin and HR see everyone;
     * anyone else (e.g. a Manager) sees only their own team and themself.
     * Salary is shown only to Admin, HR and the employee themself.
     */
    public function index(IndexEmployeeRequest $request): BaseResourceCollection
    {
        $employees = $this->employeeService->list($request->user(), $request->validated());

        return EmployeeResource::collection($employees)
            ->withMessage('Employees retrieved successfully.');
    }

    /**
     * Create an employee
     *
     * Creates the login and the employee profile together. Without a password a
     * temporary one is generated; either way a welcome email is queued.
     * Status defaults to active; an employee created as terminated gets no working login.
     * The role defaults to employee. Only an Admin may create Admin or HR users (403 otherwise).
     */
    public function store(StoreEmployeeRequest $request): JsonResponse
    {
        $employee = $this->employeeService->create($request->validated());

        return (new EmployeeResource($employee))
            ->withMessage('Employee created successfully.')
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Show an employee
     *
     * Everyone may open their own record. With employees.view: Admin and HR anyone,
     * others (e.g. a Manager) their own team.
     */
    public function show(Request $request, Employee $employee): EmployeeResource
    {
        Gate::authorize('view', $employee);

        return (new EmployeeResource($employee->load(EloquentEmployeeRepository::RELATIONS)))
            ->withMessage('Employee retrieved successfully.');
    }

    /**
     * Update an employee
     *
     * Partial update: send only the fields to change. Setting status to terminated
     * or is_active to false also logs the employee out. Giving a manager another role
     * removes them as manager of their team. Only an Admin may edit Admin
     * or HR records; others only records in their scope. Nobody can change their own
     * role, status or active flag.
     */
    public function update(UpdateEmployeeRequest $request, Employee $employee): EmployeeResource
    {
        $employee = $this->employeeService->update($employee, $request->validated(), $request->user());

        return (new EmployeeResource($employee))
            ->withMessage('Employee updated successfully.');
    }

    /**
     * Delete an employee
     *
     * Soft delete: the profile is kept but hidden, the login is deactivated and
     * logged out, and their team no longer reports to them. You cannot delete yourself.
     */
    public function destroy(Employee $employee): JsonResponse
    {
        Gate::authorize('delete', $employee);

        $this->employeeService->delete($employee);

        return response()->json([
            'success' => true,
            'message' => 'Employee deleted successfully.',
        ]);
    }

    /**
     * Restore a deleted employee
     *
     * Undoes a delete: the profile is visible again and the login works with the
     * old password (unless the status is terminated). A manager or department that
     * was deleted in the meantime is cleared; the former team is not reassigned.
     * Missing leave balances for this year are added. 409 when the employee is not deleted.
     */
    public function restore(Employee $employee): EmployeeResource
    {
        Gate::authorize('restore', $employee);

        return (new EmployeeResource($this->employeeService->restore($employee)))
            ->withMessage('Employee restored successfully.');
    }
}
