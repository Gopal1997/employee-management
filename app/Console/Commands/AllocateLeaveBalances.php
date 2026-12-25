<?php

namespace App\Console\Commands;

use App\Services\AttendanceService;
use App\Services\LeaveBalanceService;
use Illuminate\Console\Command;

class AllocateLeaveBalances extends Command
{
    protected $signature = 'leave:allocate {--year= : Year to allocate (default: the current year)}';

    protected $description = 'Give every employee who is not terminated their yearly leave days (missing balances only)';

    public function handle(LeaveBalanceService $balances): int
    {
        $year = $this->option('year') !== null ? (int) $this->option('year') : AttendanceService::now()->year;

        if ($year < 2000 || $year > 2100) {
            $this->error('The year must be between 2000 and 2100.');

            return self::FAILURE;
        }

        $created = $balances->allocateForYear($year);
        $this->info("Leave balances for {$year}: {$created} created.");

        return self::SUCCESS;
    }
}
