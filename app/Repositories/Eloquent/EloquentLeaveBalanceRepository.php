<?php

namespace App\Repositories\Eloquent;

use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Repositories\Contracts\LeaveBalanceRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class EloquentLeaveBalanceRepository implements LeaveBalanceRepositoryInterface
{
    public function forEmployeeYear(int $employeeId, int $year): Collection
    {
        return LeaveBalance::query()
            ->where('employee_id', $employeeId)
            ->where('year', $year)
            ->get()
            ->keyBy('leave_type_id');
    }

    public function allocate(int $employeeId, LeaveType $leaveType, int $year): bool
    {
        return LeaveBalance::firstOrCreate(
            ['employee_id' => $employeeId, 'leave_type_id' => $leaveType->id, 'year' => $year],
            ['allocated' => $leaveType->days_per_year, 'used' => 0],
        )->wasRecentlyCreated;
    }

    public function lockFor(int $employeeId, LeaveType $leaveType, int $year): LeaveBalance
    {
        $this->allocate($employeeId, $leaveType, $year);

        return LeaveBalance::query()
            ->where('employee_id', $employeeId)
            ->where('leave_type_id', $leaveType->id)
            ->where('year', $year)
            ->lockForUpdate()
            ->firstOrFail();
    }

    public function addUsed(LeaveBalance $balance, int $days): void
    {
        $balance->increment('used', $days);
    }
}
