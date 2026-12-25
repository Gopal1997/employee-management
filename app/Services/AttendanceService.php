<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Exceptions\BusinessException;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\User;
use App\Repositories\Contracts\AttendanceRepositoryInterface;
use App\Repositories\Contracts\EmployeeRepositoryInterface;
use App\Repositories\Contracts\LeaveRequestRepositoryInterface;
use App\Repositories\Eloquent\EloquentAttendanceRepository;
use App\Support\AttendanceRules;
use App\Support\EmployeeScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Check-in / check-out, corrections, monthly summary and the nightly
 * "mark absent" run. Dates and times use the company timezone.
 */
class AttendanceService
{
    public const DEFAULT_PER_PAGE = 31;

    public function __construct(
        private readonly AttendanceRepositoryInterface $attendances,
        private readonly LeaveRequestRepositoryInterface $leaveRequests,
        private readonly EmployeeRepositoryInterface $employees,
        private readonly WorkingDayCalculator $calculator,
    ) {}

    /**
     * Now, in the office's timezone.
     */
    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(config('company.timezone'));
    }

    /**
     * Admin and HR see everyone; anyone else their own and their team's.
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Attendance>
     */
    public function list(User $actor, array $filters): LengthAwarePaginator
    {
        $filters['team_of'] = EmployeeScope::teamOf($actor);

        return $this->attendances->paginate($filters, (int) ($filters['per_page'] ?? self::DEFAULT_PER_PAGE));
    }

    /**
     * @throws BusinessException 409 already checked in today, or on approved leave
     */
    public function checkIn(User $actor): Attendance
    {
        $employee = $this->employeeOf($actor);
        $now = self::now();
        $today = $now->format('Y-m-d');

        if ($this->attendances->findForDay($employee->id, $today)) {
            throw new BusinessException('You have already checked in today.', Response::HTTP_CONFLICT);
        }

        if ($this->leaveRequests->employeesOnApprovedLeave([$employee->id], $today) !== []) {
            throw new BusinessException('You are on approved leave today.', Response::HTTP_CONFLICT);
        }

        $checkIn = $now->format('H:i:s');

        try {
            $attendance = $this->attendances->create([
                'employee_id' => $employee->id,
                'date' => $today,
                'check_in' => $checkIn,
                'status' => AttendanceRules::statusAtCheckIn($checkIn),
            ]);
        } catch (QueryException) {
            // Two check-ins at the same moment: the unique (employee_id, date) index wins.
            throw new BusinessException('You have already checked in today.', Response::HTTP_CONFLICT);
        }

        return $attendance->load(EloquentAttendanceRepository::RELATIONS);
    }

    /**
     * @throws BusinessException 409 not checked in, or already checked out
     */
    public function checkOut(User $actor): Attendance
    {
        $employee = $this->employeeOf($actor);
        $now = self::now();

        $attendance = DB::transaction(function () use ($employee, $now) {
            $attendance = $this->attendances->findForDay($employee->id, $now->format('Y-m-d'), lock: true);

            if (! $attendance || ! $attendance->check_in) {
                throw new BusinessException('You have not checked in today.', Response::HTTP_CONFLICT);
            }

            if ($attendance->check_out) {
                throw new BusinessException('You have already checked out today.', Response::HTTP_CONFLICT);
            }

            $checkOut = $now->format('H:i:s');

            return $this->attendances->update($attendance, [
                'check_out' => $checkOut,
                'worked_minutes' => AttendanceRules::workedMinutes($attendance->check_in, $checkOut),
                'status' => AttendanceRules::statusFor($attendance->check_in, $checkOut),
            ]);
        });

        return $attendance->load(EloquentAttendanceRepository::RELATIONS);
    }

    /**
     * Correct a record (Admin/HR). Times are recalculated; without an explicit
     * status it is derived from the times again.
     *
     * @param  array{check_in?: string|null, check_out?: string|null, status?: string|null, note: string}  $data  validated
     *
     * @throws ValidationException check-out before check-in, or a check-out without a check-in
     */
    public function correct(Attendance $attendance, array $data, User $corrector): Attendance
    {
        $checkIn = array_key_exists('check_in', $data) ? $data['check_in'] : $attendance->check_in;
        $checkOut = array_key_exists('check_out', $data) ? $data['check_out'] : $attendance->check_out;
        $checkIn = $checkIn !== null ? AttendanceRules::normalise($checkIn) : null;
        $checkOut = $checkOut !== null ? AttendanceRules::normalise($checkOut) : null;

        if ($checkOut !== null && $checkIn === null) {
            throw ValidationException::withMessages(['check_in' => 'A check-out needs a check-in time.']);
        }

        try {
            $worked = $checkIn !== null && $checkOut !== null ? AttendanceRules::workedMinutes($checkIn, $checkOut) : null;
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['check_out' => $e->getMessage()]);
        }

        $status = isset($data['status']) ? AttendanceStatus::from($data['status']) : match (true) {
            $checkIn !== null && $checkOut !== null => AttendanceRules::statusFor($checkIn, $checkOut),
            $checkIn !== null => AttendanceRules::statusAtCheckIn($checkIn),
            default => $attendance->status,
        };

        // Absent / on leave days have no times.
        if (in_array($status, [AttendanceStatus::Absent, AttendanceStatus::OnLeave], true)) {
            [$checkIn, $checkOut, $worked] = [null, null, null];
        }

        $this->attendances->update($attendance, [
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'worked_minutes' => $worked,
            'status' => $status,
            'note' => $data['note'],
            'corrected_by' => $corrector->id,
        ]);

        return $attendance->load(EloquentAttendanceRepository::RELATIONS);
    }

    /**
     * Counts for one employee and month (YYYY-MM).
     *
     * @return array{month: string, working_days: int, days_recorded: int, present: int, late: int, half_day: int, absent: int, on_leave: int, worked_minutes: int, worked_hours: float}
     */
    public function summary(Employee $employee, string $month): array
    {
        $first = CarbonImmutable::createFromFormat('!Y-m', $month);
        $last = $first->endOfMonth();
        $result = $this->attendances->summaryBetween($employee->id, $first->format('Y-m-d'), $last->format('Y-m-d'));
        $counts = $result['counts'];

        return [
            'month' => $month,
            'working_days' => $this->calculator->countBetween($first, $last),
            'days_recorded' => $result['days_recorded'],
            'present' => $counts[AttendanceStatus::Present->value] ?? 0,
            'late' => $counts[AttendanceStatus::Late->value] ?? 0,
            'half_day' => $counts[AttendanceStatus::HalfDay->value] ?? 0,
            'absent' => $counts[AttendanceStatus::Absent->value] ?? 0,
            'on_leave' => $counts[AttendanceStatus::OnLeave->value] ?? 0,
            'worked_minutes' => $result['worked_minutes'],
            'worked_hours' => round($result['worked_minutes'] / 60, 2),
        ];
    }

    /**
     * For a working day, create a record for everyone expected at work who has none:
     * on_leave when they have approved leave that day, otherwise absent.
     * Weekends and holidays are skipped. Safe to run more than once.
     *
     * @return array{date: string, skipped: bool, absent: int, on_leave: int}
     */
    public function markMissing(CarbonImmutable $date): array
    {
        $day = $date->format('Y-m-d');

        if (! $this->calculator->isWorkingDay($date)) {
            return ['date' => $day, 'skipped' => true, 'absent' => 0, 'on_leave' => 0];
        }

        $missing = $this->attendances->employeesWithoutRecord($this->employees->idsExpectedAtWork($day), $day);
        $onLeave = $this->leaveRequests->employeesOnApprovedLeave($missing, $day);
        $counts = ['absent' => 0, 'on_leave' => 0];

        foreach ($missing as $employeeId) {
            $status = in_array($employeeId, $onLeave, true) ? AttendanceStatus::OnLeave : AttendanceStatus::Absent;

            try {
                $this->attendances->create(['employee_id' => $employeeId, 'date' => $day, 'status' => $status]);
                $counts[$status->value]++;
            } catch (QueryException) {
                // The employee checked in meanwhile; keep their record.
            }
        }

        return ['date' => $day, 'skipped' => false, ...$counts];
    }

    private function employeeOf(User $actor): Employee
    {
        return $actor->employee
            ?? throw new BusinessException('Only users with an employee profile can record attendance.', Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
