<?php

namespace App\Listeners;

use App\Events\EmployeeCreated;
use App\Services\LeaveBalanceService;

/**
 * Gives a new employee this year's leave balances. Not queued: the employee
 * should be able to apply for leave right after being created.
 */
class AllocateInitialLeaveBalances
{
    public function __construct(private readonly LeaveBalanceService $balances) {}

    public function handle(EmployeeCreated $event): void
    {
        $this->balances->allocateForEmployee($event->employee, (int) now()->year);
    }
}
