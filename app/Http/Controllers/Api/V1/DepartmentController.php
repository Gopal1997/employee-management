<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Department\IndexDepartmentRequest;
use App\Http\Requests\Department\StoreDepartmentRequest;
use App\Http\Requests\Department\UpdateDepartmentRequest;
use App\Http\Resources\BaseResourceCollection;
use App\Http\Resources\DepartmentResource;
use App\Models\Department;
use App\Services\DepartmentService;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;

#[Group('Departments', weight: 2)]
class DepartmentController extends Controller
{
    public function __construct(
        private readonly DepartmentService $departmentService,
    ) {}

    /**
     * List departments
     *
     * Paginated, with optional search and sorting.
     */
    public function index(IndexDepartmentRequest $request): BaseResourceCollection
    {
        $departments = $this->departmentService->list($request->validated());

        return DepartmentResource::collection($departments)
            ->withMessage('Departments retrieved successfully.');
    }

    /**
     * Create a department
     */
    public function store(StoreDepartmentRequest $request): JsonResponse
    {
        $department = $this->departmentService->create($request->validated());

        return (new DepartmentResource($department))
            ->withMessage('Department created successfully.')
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Show a department
     */
    public function show(Department $department): DepartmentResource
    {
        return (new DepartmentResource($department))
            ->withMessage('Department retrieved successfully.');
    }

    /**
     * Update a department
     *
     * Partial update: send only the fields to change.
     */
    public function update(UpdateDepartmentRequest $request, Department $department): DepartmentResource
    {
        $department = $this->departmentService->update($department, $request->validated());

        return (new DepartmentResource($department))
            ->withMessage('Department updated successfully.');
    }

    /**
     * Delete a department
     *
     * Soft delete: the record is kept in the database but no longer listed.
     */
    public function destroy(Department $department): JsonResponse
    {
        $this->departmentService->delete($department);

        return response()->json([
            'success' => true,
            'message' => 'Department deleted successfully.',
        ]);
    }
}
