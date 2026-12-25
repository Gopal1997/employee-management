<?php

namespace App\Console\Commands;

use App\Jobs\MarkAbsentEmployeesJob;
use App\Services\AttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

class MarkAbsentEmployees extends Command
{
    protected $signature = 'attendance:mark-absent
        {--date= : Day to close, Y-m-d (default: today in the company timezone)}
        {--queue : Dispatch to the queue instead of running now}';

    protected $description = 'Mark employees with no attendance on a working day as absent (or on leave)';

    public function handle(AttendanceService $attendance): int
    {
        try {
            $date = $this->option('date') !== null
                ? CarbonImmutable::createFromFormat('!Y-m-d', (string) $this->option('date'), config('company.timezone'))
                : AttendanceService::now()->startOfDay();
        } catch (Throwable) {
            $date = false;
        }

        if (! $date) {
            $this->error('The date must be in the format Y-m-d.');

            return self::FAILURE;
        }

        if ($this->option('queue')) {
            MarkAbsentEmployeesJob::dispatch($date->format('Y-m-d'));
            $this->info("Queued for {$date->format('Y-m-d')}.");

            return self::SUCCESS;
        }

        $result = $attendance->markMissing($date);

        $this->info($result['skipped']
            ? "{$result['date']} is not a working day; nothing marked."
            : "{$result['date']}: {$result['absent']} absent, {$result['on_leave']} on leave.");

        return self::SUCCESS;
    }
}
