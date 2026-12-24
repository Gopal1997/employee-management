<?php

namespace App\Events;

use App\Models\Employee;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired after an employee (login + profile) has been created, by the API or the CSV import.
 * ShouldDispatchAfterCommit: if fired inside a transaction, listeners run only once it commits.
 */
class EmployeeCreated implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    /**
     * @param  string|null  $temporaryPassword  set only when the system generated the password
     */
    public function __construct(
        public readonly Employee $employee,
        public readonly ?string $temporaryPassword = null,
    ) {}
}
