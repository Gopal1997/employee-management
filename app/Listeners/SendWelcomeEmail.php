<?php

namespace App\Listeners;

use App\Events\EmployeeCreated;
use App\Mail\WelcomeEmployeeMail;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Mail;

/**
 * Sends the welcome email in the background (queued), so creating an employee stays fast.
 * ShouldBeEncrypted: the temporary password is encrypted while the job waits in the queue.
 */
class SendWelcomeEmail implements ShouldBeEncrypted, ShouldQueue
{
    public int $tries = 3;

    /** Seconds to wait before each retry. */
    public array $backoff = [10, 60];

    public function handle(EmployeeCreated $event): void
    {
        $user = $event->employee->user;

        Mail::to($user->email)->send(new WelcomeEmployeeMail(
            name: $user->name,
            email: $user->email,
            employeeCode: (string) $event->employee->employee_code,
            temporaryPassword: $event->temporaryPassword,
        ));
    }
}
