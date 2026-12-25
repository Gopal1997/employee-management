<?php

namespace App\Repositories\Contracts;

use App\Enums\LeaveStatus;
use App\Models\LeaveRequest;
use Illuminate\Pagination\LengthAwarePaginator;

interface LeaveRequestRepositoryInterface
{
    /**
     * Newest start date first. "team_of" (set by the service) limits the list to
     * that employee and their direct reports.
     *
     * @param  array{team_of?: int|null, employee_id?: int|null, status?: string|null, leave_type_id?: int|null, from?: string|null, to?: string|null}  $filters
     * @return LengthAwarePaginator<int, LeaveRequest>
     */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): LeaveRequest;

    /**
     * True when the employee has a pending or approved request that overlaps the dates.
     */
    public function hasOverlap(int $employeeId, string $startDate, string $endDate): bool;

    /**
     * Working days of the employee's pending requests of this type starting in the year.
     */
    public function pendingDays(int $employeeId, int $leaveTypeId, int $year): int;

    /**
     * Pending days per leave type for the employee and year, keyed by leave_type_id.
     *
     * @return array<int, int>
     */
    public function pendingDaysByType(int $employeeId, int $year): array;

    /**
     * Re-read the request with a row lock, for the rest of the transaction.
     */
    public function lock(LeaveRequest $request): LeaveRequest;

    public function setStatus(LeaveRequest $request, LeaveStatus $status, ?int $reviewerId = null, ?string $note = null): LeaveRequest;

    public function existsForLeaveType(int $leaveTypeId): bool;

    /**
     * Ids of the given employees who are on approved leave on the date.
     *
     * @param  list<int>  $employeeIds
     * @return list<int>
     */
    public function employeesOnApprovedLeave(array $employeeIds, string $date): array;

    /**
     * The employee's approved requests overlapping the date range, with their leave type.
     *
     * @return list<LeaveRequest>
     */
    public function approvedOverlapping(int $employeeId, string $startDate, string $endDate): array;
}
