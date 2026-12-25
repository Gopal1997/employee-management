<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\LeaveType;
use App\Repositories\Contracts\EmployeeRepositoryInterface;
use App\Repositories\Contracts\LeaveBalanceRepositoryInterface;
use App\Repositories\Contracts\LeaveRequestRepositoryInterface;

/**
 * Yearly leave balances: one row per employee, leave type and year.
 * remaining = allocated - used (approved days); available = remaining - pending days.
 */
class LeaveBalanceService
{
    public function __construct(
        private readonly LeaveBalanceRepositoryInterface $balances,
        private readonly LeaveRequestRepositoryInterface $requests,
        private readonly EmployeeRepositoryInterface $employees,
    ) {}

    /**
     * Give one employee every leave type's yearly days for the year (missing rows only).
     *
     * @return int rows created
     */
    public function allocateForEmployee(Employee $employee, int $year): int
    {
        $created = 0;

        foreach (LeaveType::query()->orderBy('id')->get() as $leaveType) {
            $created += (int) $this->balances->allocate($employee->id, $leaveType, $year);
        }

        return $created;
    }

    /**
     * Allocate the year for every employee who is not terminated. Safe to run again:
     * existing balances are never changed or duplicated.
     *
     * @return int rows created
     */
    public function allocateForYear(int $year): int
    {
        $leaveTypes = LeaveType::query()->orderBy('id')->get();
        $created = 0;

        foreach ($this->employees->activeIds() as $employeeId) {
            foreach ($leaveTypes as $leaveType) {
                $created += (int) $this->balances->allocate($employeeId, $leaveType, $year);
            }
        }

        return $created;
    }

    /**
     * The employee's balance for every leave type in the year. A type without a row
     * yet is shown with its full yearly days (nothing is written by reading).
     *
     * @return list<array{leave_type: LeaveType, year: int, allocated: int, used: int, pending: int, remaining: int, available: int}>
     */
    public function summary(Employee $employee, int $year): array
    {
        $rows = $this->balances->forEmployeeYear($employee->id, $year);
        $pending = $this->requests->pendingDaysByType($employee->id, $year);
        $summary = [];

        foreach (LeaveType::query()->orderBy('name')->get() as $leaveType) {
            $balance = $rows->get($leaveType->id);
            $allocated = $balance?->allocated ?? $leaveType->days_per_year;
            $used = $balance?->used ?? 0;
            $pendingDays = $pending[$leaveType->id] ?? 0;
            $remaining = max(0, $allocated - $used);

            $summary[] = [
                'leave_type' => $leaveType,
                'year' => $year,
                'allocated' => $allocated,
                'used' => $used,
                'pending' => $pendingDays,
                'remaining' => $remaining,
                'available' => $leaveType->is_paid ? max(0, $remaining - $pendingDays) : 0,
            ];
        }

        return $summary;
    }
}
