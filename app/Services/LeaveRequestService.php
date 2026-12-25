<?php

namespace App\Services;

use App\Enums\LeaveStatus;
use App\Events\LeaveRequestReviewed;
use App\Events\LeaveRequestSubmitted;
use App\Exceptions\BusinessException;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Repositories\Contracts\LeaveBalanceRepositoryInterface;
use App\Repositories\Contracts\LeaveRequestRepositoryInterface;
use App\Repositories\Eloquent\EloquentLeaveRequestRepository;
use App\Support\EmployeeScope;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The leave workflow: apply → pending → approved / rejected, or cancelled by the owner.
 *
 * Rules: total_days counts working days only; dates may not overlap the employee's
 * other pending/approved leave; a paid type needs enough available days (remaining
 * minus days already requested and pending); approving deducts the balance in the
 * same transaction, with the balance row locked so two approvals cannot overspend it.
 */
class LeaveRequestService
{
    public const DEFAULT_PER_PAGE = 15;

    public function __construct(
        private readonly LeaveRequestRepositoryInterface $requests,
        private readonly LeaveBalanceRepositoryInterface $balances,
        private readonly WorkingDayCalculator $calculator,
    ) {}

    /**
     * Admin and HR see every request; anyone else their own and their team's.
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, LeaveRequest>
     */
    public function list(User $actor, array $filters): LengthAwarePaginator
    {
        $filters['team_of'] = EmployeeScope::teamOf($actor);

        return $this->requests->paginate($filters, (int) ($filters['per_page'] ?? self::DEFAULT_PER_PAGE));
    }

    /**
     * @param  array{leave_type_id: int, start_date: string, end_date: string, reason: string}  $data  validated
     *
     * @throws BusinessException 409 overlapping leave, 422 without employee profile
     * @throws ValidationException no working days, or not enough balance
     */
    public function apply(User $actor, array $data): LeaveRequest
    {
        $employee = $actor->employee
            ?? throw new BusinessException('Only users with an employee profile can apply for leave.', Response::HTTP_UNPROCESSABLE_ENTITY);

        $leaveType = LeaveType::findOrFail($data['leave_type_id']);
        $start = CarbonImmutable::parse($data['start_date']);
        $end = CarbonImmutable::parse($data['end_date']);
        $totalDays = $this->calculator->countBetween($start, $end);

        if ($totalDays === 0) {
            throw ValidationException::withMessages([
                'start_date' => 'The selected dates have no working days (only weekends or holidays).',
            ]);
        }

        $request = DB::transaction(function () use ($employee, $leaveType, $start, $end, $totalDays, $data) {
            // Locking the balance row also serialises two requests from the same employee.
            $balance = $this->balances->lockFor($employee->id, $leaveType, $start->year);

            if ($this->requests->hasOverlap($employee->id, $start->format('Y-m-d'), $end->format('Y-m-d'))) {
                throw new BusinessException('You already have leave requested or approved on some of these dates.', Response::HTTP_CONFLICT);
            }

            if ($leaveType->is_paid) {
                $available = $balance->remaining() - $this->requests->pendingDays($employee->id, $leaveType->id, $start->year);

                if ($totalDays > $available) {
                    throw ValidationException::withMessages([
                        'leave_type_id' => "Not enough {$leaveType->name} balance: {$totalDays} day(s) requested, ".max(0, $available).' available.',
                    ]);
                }
            }

            return $this->requests->create([
                'employee_id' => $employee->id,
                'leave_type_id' => $leaveType->id,
                'start_date' => $start->format('Y-m-d'),
                'end_date' => $end->format('Y-m-d'),
                'total_days' => $totalDays,
                'reason' => $data['reason'],
            ]);
        });

        LeaveRequestSubmitted::dispatch($request);

        return $request->load(EloquentLeaveRequestRepository::RELATIONS);
    }

    /**
     * @throws BusinessException 409 when not pending
     * @throws ValidationException when the balance is no longer enough
     */
    public function approve(LeaveRequest $request, User $reviewer, ?string $note): LeaveRequest
    {
        $request = DB::transaction(function () use ($request, $reviewer, $note) {
            $request = $this->lockPending($request, 'approved');
            $balance = $this->balances->lockFor($request->employee_id, $request->leaveType, $request->start_date->year);

            if ($request->leaveType->is_paid && $request->total_days > $balance->remaining()) {
                throw ValidationException::withMessages([
                    'leave_type_id' => "Not enough {$request->leaveType->name} balance left to approve this request.",
                ]);
            }

            // Unpaid days are counted too, so reports can see how much unpaid leave was taken.
            $this->balances->addUsed($balance, $request->total_days);

            return $this->requests->setStatus($request, LeaveStatus::Approved, $reviewer->id, $note);
        });

        LeaveRequestReviewed::dispatch($request);

        return $request->load(EloquentLeaveRequestRepository::RELATIONS);
    }

    /**
     * @throws BusinessException 409 when not pending
     */
    public function reject(LeaveRequest $request, User $reviewer, string $note): LeaveRequest
    {
        $request = DB::transaction(function () use ($request, $reviewer, $note) {
            $request = $this->lockPending($request, 'rejected');

            return $this->requests->setStatus($request, LeaveStatus::Rejected, $reviewer->id, $note);
        });

        LeaveRequestReviewed::dispatch($request);

        return $request->load(EloquentLeaveRequestRepository::RELATIONS);
    }

    /**
     * @throws BusinessException 409 when not pending
     */
    public function cancel(LeaveRequest $request): LeaveRequest
    {
        $request = DB::transaction(function () use ($request) {
            return $this->requests->setStatus($this->lockPending($request, 'cancelled'), LeaveStatus::Cancelled);
        });

        return $request->load(EloquentLeaveRequestRepository::RELATIONS);
    }

    /**
     * Re-read the request with a lock and make sure it is still pending.
     */
    private function lockPending(LeaveRequest $request, string $action): LeaveRequest
    {
        $locked = $this->requests->lock($request);

        if (! $locked->isPending()) {
            throw new BusinessException(
                "Only pending leave requests can be {$action}; this one is {$locked->status->value}.",
                Response::HTTP_CONFLICT,
            );
        }

        return $locked;
    }
}
