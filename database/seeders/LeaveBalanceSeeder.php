<?php

namespace Database\Seeders;

use App\Services\AttendanceService;
use App\Services\LeaveBalanceService;
use Illuminate\Database\Seeder;

class LeaveBalanceSeeder extends Seeder
{
    /**
     * This year's leave balances for every employee (missing rows only).
     */
    public function run(LeaveBalanceService $balances): void
    {
        $balances->allocateForYear(AttendanceService::now()->year);
    }
}
