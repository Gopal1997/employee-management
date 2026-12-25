<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Delete API tokens that expired more than 24 hours ago.
Schedule::command('sanctum:prune-expired --hours=24')->daily();

// Close the working day: no check-in means absent (or on leave). Company timezone.
// The command only queues MarkAbsentEmployeesJob, so a queue worker does the work.
Schedule::command('attendance:mark-absent --queue')
    ->dailyAt('23:55')
    ->timezone(config('company.timezone'))
    ->withoutOverlapping();

// New year's leave balances for everyone (existing balances are left alone).
Schedule::command('leave:allocate')->yearlyOn(1, 1, '00:05')->timezone(config('company.timezone'));
