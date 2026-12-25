<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ResolvesTargetEmployee;
use App\Http\Controllers\Controller;
use App\Http\Requests\Leave\IndexLeaveBalanceRequest;
use App\Http\Resources\BaseResourceCollection;
use App\Http\Resources\LeaveBalanceResource;
use App\Services\AttendanceService;
use App\Services\LeaveBalanceService;
use Dedoc\Scramble\Attributes\Group;

#[Group('Leave', weight: 7)]
class LeaveBalanceController extends Controller
{
    use ResolvesTargetEmployee;

    public function __construct(
        private readonly LeaveBalanceService $balanceService,
    ) {}

    /**
     * Leave balances
     *
     * Allocated, used, pending, remaining and available days per leave type for one
     * year. Default: your own balances for the current year. With employee_id: Admin
     * and HR anyone, a Manager their team (403 otherwise).
     */
    public function index(IndexLeaveBalanceRequest $request): BaseResourceCollection
    {
        $employee = $this->targetEmployee($request->user(), $request->integer('employee_id') ?: null);
        $year = $request->integer('year') ?: AttendanceService::now()->year;

        return LeaveBalanceResource::collection($this->balanceService->summary($employee, $year))
            ->withMessage('Leave balances retrieved successfully.');
    }
}
