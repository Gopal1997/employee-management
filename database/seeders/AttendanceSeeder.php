<?php

namespace Database\Seeders;

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Repositories\Contracts\EmployeeRepositoryInterface;
use App\Repositories\Contracts\LeaveRequestRepositoryInterface;
use App\Services\AttendanceService;
use App\Services\WorkingDayCalculator;
use App\Support\AttendanceRules;
use Illuminate\Database\Seeder;

class AttendanceSeeder extends Seeder
{
    private const DAYS = 10;

    /**
     * Demo attendance for the last 10 working days (not today), mostly on time with
     * some late, half and absent days. Existing records are kept. Skipped in production.
     */
    public function run(
        WorkingDayCalculator $calculator,
        EmployeeRepositoryInterface $employees,
        LeaveRequestRepositoryInterface $leaveRequests,
    ): void {
        if (app()->isProduction()) {
            return;
        }

        $day = AttendanceService::now()->startOfDay();
        $seeded = 0;

        while ($seeded < self::DAYS) {
            $day = $day->subDay();

            if (! $calculator->isWorkingDay($day)) {
                continue;
            }

            $date = $day->format('Y-m-d');
            $expected = $employees->idsExpectedAtWork($date);
            $onLeave = $leaveRequests->employeesOnApprovedLeave($expected, $date);

            foreach ($expected as $employeeId) {
                Attendance::firstOrCreate(
                    ['employee_id' => $employeeId, 'date' => $date],
                    in_array($employeeId, $onLeave, true)
                        ? ['status' => AttendanceStatus::OnLeave]
                        : $this->randomDay(),
                );
            }

            $seeded++;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function randomDay(): array
    {
        $roll = random_int(1, 100);

        if ($roll <= 5) {
            return ['status' => AttendanceStatus::Absent];
        }

        $checkIn = match (true) {
            $roll <= 20 => sprintf('09:%02d:00', random_int(31, 59)),  // late
            default => sprintf('09:%02d:00', random_int(0, 29)),
        };
        $checkOut = $roll <= 25 && $roll > 20
            ? sprintf('12:%02d:00', random_int(0, 59))                 // half day
            : sprintf('18:%02d:00', random_int(0, 45));

        return [
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'worked_minutes' => AttendanceRules::workedMinutes($checkIn, $checkOut),
            'status' => AttendanceRules::statusFor($checkIn, $checkOut),
        ];
    }
}
