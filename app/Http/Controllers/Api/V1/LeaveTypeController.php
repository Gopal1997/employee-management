<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\LeaveType\IndexLeaveTypeRequest;
use App\Http\Requests\LeaveType\StoreLeaveTypeRequest;
use App\Http\Requests\LeaveType\UpdateLeaveTypeRequest;
use App\Http\Resources\BaseResourceCollection;
use App\Http\Resources\LeaveTypeResource;
use App\Models\LeaveType;
use App\Services\LeaveTypeService;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;

#[Group('Leave Types', weight: 6)]
class LeaveTypeController extends Controller
{
    public function __construct(
        private readonly LeaveTypeService $leaveTypeService,
    ) {}

    /**
     * List leave types
     *
     * Kinds of leave with their yearly days, e.g. Casual 12, Sick 8.
     */
    public function index(IndexLeaveTypeRequest $request): BaseResourceCollection
    {
        return LeaveTypeResource::collection($this->leaveTypeService->list($request->validated()))
            ->withMessage('Leave types retrieved successfully.');
    }

    /**
     * Create a leave type
     *
     * Name and code are unique; the code is stored in upper case. An unpaid type
     * (is_paid false) always gets days_per_year 0.
     */
    public function store(StoreLeaveTypeRequest $request): JsonResponse
    {
        return (new LeaveTypeResource($this->leaveTypeService->create($request->validated())))
            ->withMessage('Leave type created successfully.')
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Show a leave type
     */
    public function show(LeaveType $leaveType): LeaveTypeResource
    {
        return (new LeaveTypeResource($leaveType))->withMessage('Leave type retrieved successfully.');
    }

    /**
     * Update a leave type
     *
     * Partial update: send only the fields to change.
     */
    public function update(UpdateLeaveTypeRequest $request, LeaveType $leaveType): LeaveTypeResource
    {
        return (new LeaveTypeResource($this->leaveTypeService->update($leaveType, $request->validated())))
            ->withMessage('Leave type updated successfully.');
    }

    /**
     * Delete a leave type
     */
    public function destroy(LeaveType $leaveType): JsonResponse
    {
        $this->leaveTypeService->delete($leaveType);

        return response()->json([
            'success' => true,
            'message' => 'Leave type deleted successfully.',
        ]);
    }
}
