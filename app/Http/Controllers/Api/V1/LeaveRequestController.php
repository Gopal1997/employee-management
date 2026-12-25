<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Leave\ApproveLeaveRequestRequest;
use App\Http\Requests\Leave\IndexLeaveRequestRequest;
use App\Http\Requests\Leave\RejectLeaveRequestRequest;
use App\Http\Requests\Leave\StoreLeaveRequestRequest;
use App\Http\Resources\BaseResourceCollection;
use App\Http\Resources\LeaveRequestResource;
use App\Models\LeaveRequest;
use App\Repositories\Eloquent\EloquentLeaveRequestRepository;
use App\Services\LeaveRequestService;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

#[Group('Leave', weight: 7)]
class LeaveRequestController extends Controller
{
    public function __construct(
        private readonly LeaveRequestService $leaveService,
    ) {}

    /**
     * List leave requests
     *
     * Newest first. Admin and HR see every request; anyone else their own and their
     * team's (a Manager uses this to find requests waiting for approval: status=pending).
     */
    public function index(IndexLeaveRequestRequest $request): BaseResourceCollection
    {
        return LeaveRequestResource::collection($this->leaveService->list($request->user(), $request->validated()))
            ->withMessage('Leave requests retrieved successfully.');
    }

    /**
     * Apply for leave
     *
     * total_days counts working days only (weekends and holidays are free). Paid leave
     * needs enough available balance (422); dates may not overlap your other pending or
     * approved leave (409). Your manager, or HR when you have none, is emailed.
     */
    public function store(StoreLeaveRequestRequest $request): JsonResponse
    {
        return (new LeaveRequestResource($this->leaveService->apply($request->user(), $request->validated())))
            ->withMessage('Leave request submitted successfully.')
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Show a leave request
     */
    public function show(LeaveRequest $leaveRequest): LeaveRequestResource
    {
        Gate::authorize('view', $leaveRequest);

        return (new LeaveRequestResource($leaveRequest->load(EloquentLeaveRequestRepository::RELATIONS)))
            ->withMessage('Leave request retrieved successfully.');
    }

    /**
     * Approve a leave request
     *
     * Admin and HR may approve anyone's request, a Manager their direct reports', and
     * nobody their own (403). Only pending requests (409). The days are taken from the
     * balance and the employee is emailed.
     */
    public function approve(ApproveLeaveRequestRequest $request, LeaveRequest $leaveRequest): LeaveRequestResource
    {
        Gate::authorize('review', $leaveRequest);

        $approved = $this->leaveService->approve($leaveRequest, $request->user(), $request->validated('review_note'));

        return (new LeaveRequestResource($approved))->withMessage('Leave request approved successfully.');
    }

    /**
     * Reject a leave request
     *
     * Same reviewers as approve; a note for the employee is required. The balance is
     * not touched and the employee is emailed.
     */
    public function reject(RejectLeaveRequestRequest $request, LeaveRequest $leaveRequest): LeaveRequestResource
    {
        Gate::authorize('review', $leaveRequest);

        $rejected = $this->leaveService->reject($leaveRequest, $request->user(), $request->validated('review_note'));

        return (new LeaveRequestResource($rejected))->withMessage('Leave request rejected successfully.');
    }

    /**
     * Cancel a leave request
     *
     * The employee who applied may cancel their own request while it is still pending (409 otherwise).
     */
    public function cancel(Request $request, LeaveRequest $leaveRequest): LeaveRequestResource
    {
        Gate::authorize('cancel', $leaveRequest);

        return (new LeaveRequestResource($this->leaveService->cancel($leaveRequest)))
            ->withMessage('Leave request cancelled successfully.');
    }
}
