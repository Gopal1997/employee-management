<?php

namespace App\Listeners;

use App\Events\LeaveRequestReviewed;
use App\Mail\LeaveRequestReviewedMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Mail;

/**
 * Emails the employee when their leave is approved or rejected (queued).
 */
class NotifyEmployeeOfLeaveDecision implements ShouldQueue
{
    public int $tries = 3;

    /** Seconds to wait before each retry. */
    public array $backoff = [10, 60];

    public function handle(LeaveRequestReviewed $event): void
    {
        $request = $event->leaveRequest->loadMissing(['employee.user', 'leaveType', 'reviewer']);

        Mail::to($request->employee->user->email)->send(new LeaveRequestReviewedMail($request));
    }
}
