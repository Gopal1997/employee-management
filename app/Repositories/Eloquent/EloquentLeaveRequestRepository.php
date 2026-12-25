<?php

namespace App\Repositories\Eloquent;

use App\Enums\LeaveStatus;
use App\Models\LeaveRequest;
use App\Repositories\Contracts\LeaveRequestRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class EloquentLeaveRequestRepository implements LeaveRequestRepositoryInterface
{
    /**
     * Relations every leave request response needs (eager loaded to avoid N+1 queries).
     */
    public const RELATIONS = ['employee.user', 'employee.manager.user', 'leaveType', 'reviewer'];

    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        return LeaveRequest::query()
            ->with(self::RELATIONS)
            ->when($filters['team_of'] ?? null, fn (Builder $q, int $id) => $q->whereHas(
                'employee',
                fn (Builder $e) => $e->where('id', $id)->orWhere('manager_id', $id),
            ))
            ->when($filters['employee_id'] ?? null, fn (Builder $q, $id) => $q->where('employee_id', $id))
            ->when($filters['status'] ?? null, fn (Builder $q, $status) => $q->where('status', $status))
            ->when($filters['leave_type_id'] ?? null, fn (Builder $q, $id) => $q->where('leave_type_id', $id))
            // Requests overlapping the from/to window.
            ->when($filters['from'] ?? null, fn (Builder $q, $from) => $q->where('end_date', '>=', $from))
            ->when($filters['to'] ?? null, fn (Builder $q, $to) => $q->where('start_date', '<=', $to))
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function create(array $data): LeaveRequest
    {
        return LeaveRequest::create($data);
    }

    public function hasOverlap(int $employeeId, string $startDate, string $endDate): bool
    {
        return LeaveRequest::query()
            ->where('employee_id', $employeeId)
            ->whereIn('status', LeaveStatus::active())
            ->where('start_date', '<=', $endDate)
            ->where('end_date', '>=', $startDate)
            ->exists();
    }

    public function pendingDays(int $employeeId, int $leaveTypeId, int $year): int
    {
        return (int) LeaveRequest::query()
            ->where('employee_id', $employeeId)
            ->where('leave_type_id', $leaveTypeId)
            ->where('status', LeaveStatus::Pending)
            ->whereYear('start_date', $year)
            ->sum('total_days');
    }

    public function pendingDaysByType(int $employeeId, int $year): array
    {
        return LeaveRequest::query()
            ->where('employee_id', $employeeId)
            ->where('status', LeaveStatus::Pending)
            ->whereYear('start_date', $year)
            ->groupBy('leave_type_id')
            ->selectRaw('leave_type_id, SUM(total_days) as days')
            ->pluck('days', 'leave_type_id')
            ->map(fn ($days) => (int) $days)
            ->all();
    }

    public function lock(LeaveRequest $request): LeaveRequest
    {
        return LeaveRequest::query()->with('leaveType')->lockForUpdate()->findOrFail($request->id);
    }

    public function setStatus(LeaveRequest $request, LeaveStatus $status, ?int $reviewerId = null, ?string $note = null): LeaveRequest
    {
        $request->status = $status;

        if ($reviewerId !== null) {
            $request->reviewed_by = $reviewerId;
            $request->reviewed_at = now();
            $request->review_note = $note;
        }

        $request->save();

        return $request;
    }

    public function existsForLeaveType(int $leaveTypeId): bool
    {
        return LeaveRequest::query()->where('leave_type_id', $leaveTypeId)->exists();
    }

    public function employeesOnApprovedLeave(array $employeeIds, string $date): array
    {
        return LeaveRequest::query()
            ->whereIn('employee_id', $employeeIds)
            ->where('status', LeaveStatus::Approved)
            ->where('start_date', '<=', $date)
            ->where('end_date', '>=', $date)
            ->distinct()
            ->pluck('employee_id')
            ->all();
    }

    public function approvedOverlapping(int $employeeId, string $startDate, string $endDate): array
    {
        return LeaveRequest::query()
            ->with('leaveType')
            ->where('employee_id', $employeeId)
            ->where('status', LeaveStatus::Approved)
            ->where('start_date', '<=', $endDate)
            ->where('end_date', '>=', $startDate)
            ->get()
            ->all();
    }
}
