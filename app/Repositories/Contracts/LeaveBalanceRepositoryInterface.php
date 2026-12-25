<?php

namespace App\Repositories\Contracts;

use App\Models\LeaveBalance;
use App\Models\LeaveType;
use Illuminate\Database\Eloquent\Collection;

interface LeaveBalanceRepositoryInterface
{
    /**
     * The employee's balances for a year, keyed by leave_type_id.
     *
     * @return Collection<int, LeaveBalance>
     */
    public function forEmployeeYear(int $employeeId, int $year): Collection;

    /**
     * Create the balance with the type's yearly days if it does not exist yet.
     * Returns true when a row was created.
     */
    public function allocate(int $employeeId, LeaveType $leaveType, int $year): bool;

    /**
     * The balance row, locked for the rest of the transaction (created first if missing).
     */
    public function lockFor(int $employeeId, LeaveType $leaveType, int $year): LeaveBalance;

    public function addUsed(LeaveBalance $balance, int $days): void;
}
