<?php

namespace Database\Seeders;

use App\Enums\LeaveStatus;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\WorkingDayCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

class LeaveRequestSeeder extends Seeder
{
    /**
     * Demo leave: one pending, one approved and one rejected request for the demo
     * employee, so the review flow can be tried at once. Skipped in production and
     * when the demo employee already has requests.
     */
    public function run(WorkingDayCalculator $calculator): void
    {
        if (app()->isProduction()) {
            return;
        }

        $employee = User::where('email', 'employee@example.com')->first()?->employee;
        $manager = User::where('email', 'manager@example.com')->first();
        $casual = LeaveType::where('code', 'CL')->first();
        $sick = LeaveType::where('code', 'SL')->first();

        if (! $employee || ! $casual || ! $sick || $employee->leaveRequests()->exists()) {
            return;
        }

        $today = AttendanceService::now()->startOfDay();
        $nextMonday = $today->next(CarbonImmutable::MONDAY);
        $lastMonday = $today->previous(CarbonImmutable::MONDAY)->subWeek();

        // Upcoming casual leave, waiting for the manager.
        $this->add($calculator, $employee, $casual, $nextMonday->addWeek(), $nextMonday->addWeek()->addDays(2), 'Family function out of town.', LeaveStatus::Pending);

        // Past sick day, approved; the balance shows it as used.
        if ($lastMonday->year === $today->year) {
            $this->add($calculator, $employee, $sick, $lastMonday, $lastMonday, 'Fever.', LeaveStatus::Approved, $manager, 'Get well soon.');
        }

        // Rejected request, with the reason.
        $this->add($calculator, $employee, $casual, $nextMonday, $nextMonday, 'Personal work.', LeaveStatus::Rejected, $manager, 'Release day, please pick another date.');
    }

    private function add(
        WorkingDayCalculator $calculator,
        Employee $employee,
        LeaveType $leaveType,
        CarbonImmutable $start,
        CarbonImmutable $end,
        string $reason,
        LeaveStatus $status,
        ?User $reviewer = null,
        ?string $note = null,
    ): void {
        $days = $calculator->countBetween($start, $end);

        if ($days === 0) {
            return;
        }

        $request = new LeaveRequest([
            'employee_id' => $employee->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => $start->format('Y-m-d'),
            'end_date' => $end->format('Y-m-d'),
            'total_days' => $days,
            'reason' => $reason,
        ]);
        $request->status = $status;

        if ($status !== LeaveStatus::Pending) {
            $request->reviewed_by = $reviewer?->id;
            $request->reviewed_at = now();
            $request->review_note = $note;
        }

        $request->save();

        if ($status === LeaveStatus::Approved) {
            LeaveBalance::query()
                ->where(['employee_id' => $employee->id, 'leave_type_id' => $leaveType->id, 'year' => $start->year])
                ->increment('used', $days);
        }
    }
}
