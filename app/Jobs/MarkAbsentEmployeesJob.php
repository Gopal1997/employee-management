<?php

namespace App\Jobs;

use App\Services\AttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * End of day: everyone expected at work who did not check in gets an "absent"
 * record, or "on_leave" when they have approved leave. Weekends and holidays are
 * skipped. Safe to run twice for the same day.
 */
class MarkAbsentEmployeesJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    /**
     * @param  string  $date  Y-m-d, company timezone
     */
    public function __construct(public readonly string $date) {}

    public function handle(AttendanceService $attendance): void
    {
        $result = $attendance->markMissing(CarbonImmutable::parse($this->date, config('company.timezone')));

        Log::info('Attendance: missing days marked.', $result);
    }
}
