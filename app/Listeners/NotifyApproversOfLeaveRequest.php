<?php

namespace App\Listeners;

use App\Enums\PermissionType;
use App\Enums\RoleType;
use App\Events\LeaveRequestSubmitted;
use App\Mail\LeaveRequestSubmittedMail;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Mail;

/**
 * Emails the requester's manager, or every active HR user when the employee
 * has no manager (queued).
 */
class NotifyApproversOfLeaveRequest implements ShouldQueue
{
    public int $tries = 3;

    /** Seconds to wait before each retry. */
    public array $backoff = [10, 60];

    public function handle(LeaveRequestSubmitted $event): void
    {
        $request = $event->leaveRequest->loadMissing(['employee.user', 'employee.manager.user', 'leaveType']);

        foreach ($this->approvers($request->employee->manager?->user) as $approver) {
            Mail::to($approver->email)->send(new LeaveRequestSubmittedMail($request, $approver->name));
        }
    }

    /**
     * @return list<User>
     */
    private function approvers(?User $manager): array
    {
        if ($manager && $manager->is_active && $manager->hasPermission(PermissionType::LeaveRequestsReview)) {
            return [$manager];
        }

        return User::query()
            ->where('is_active', true)
            ->whereHas('role', fn ($q) => $q->where('slug', RoleType::Hr->value))
            ->get()
            ->all();
    }
}
