<?php

namespace Tests\Feature\Attendance;

use App\Enums\AttendanceStatus;
use App\Enums\EmployeeStatus;
use App\Enums\LeaveStatus;
use App\Enums\RoleType;
use App\Jobs\MarkAbsentEmployeesJob;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\AttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Office time is Asia/Kolkata; Monday 28 December 2026 is a working day,
 * Saturday 26 December a weekend.
 */
class AttendanceApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/attendance';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'company.timezone' => 'Asia/Kolkata',
            'company.weekend_days' => [6, 7],
            'company.office_start' => '09:30',
            'company.half_day_hours' => 4,
        ]);
    }

    private function at(string $officeTime): void
    {
        $this->travelTo(CarbonImmutable::parse($officeTime, 'Asia/Kolkata'));
    }

    private function employee(RoleType $role = RoleType::Employee, ?Employee $manager = null): Employee
    {
        $factory = Employee::factory()->withRole($role)->state(['date_of_joining' => '2020-01-01']);

        return ($manager ? $factory->managedBy($manager) : $factory)->create();
    }

    private function as(Employee|User $who): static
    {
        return $this->actingAs($who instanceof Employee ? $who->user : $who, 'sanctum');
    }

    // Check-in / check-out

    public function test_check_in_on_time_and_late(): void
    {
        $this->at('2026-12-28 09:10');
        $onTime = $this->employee();

        $this->as($onTime)->postJson(self::URL.'/check-in')
            ->assertCreated()
            ->assertJsonPath('message', 'Checked in successfully.')
            ->assertJsonPath('data.date', '2026-12-28')
            ->assertJsonPath('data.check_in', '09:10')
            ->assertJsonPath('data.check_out', null)
            ->assertJsonPath('data.status', 'present');

        $this->at('2026-12-28 09:45');
        $this->as($this->employee())->postJson(self::URL.'/check-in')
            ->assertCreated()->assertJsonPath('data.status', 'late');
    }

    public function test_the_office_date_is_used_not_utc(): void
    {
        // 00:30 on the 29th in India is still the 28th in UTC.
        $this->at('2026-12-29 00:30');

        $this->as($this->employee())->postJson(self::URL.'/check-in')
            ->assertCreated()->assertJsonPath('data.date', '2026-12-29');
    }

    public function test_one_check_in_per_day(): void
    {
        $this->at('2026-12-28 09:10');
        $employee = $this->employee();
        $this->as($employee)->postJson(self::URL.'/check-in')->assertCreated();

        $this->as($employee)->postJson(self::URL.'/check-in')
            ->assertConflict()->assertJsonPath('message', 'You have already checked in today.');
    }

    public function test_no_check_in_on_approved_leave(): void
    {
        $this->at('2026-12-28 09:10');
        $employee = $this->employee();
        LeaveRequest::factory()->between('2026-12-28', '2026-12-29', 2)->withStatus(LeaveStatus::Approved)
            ->create(['employee_id' => $employee->id]);

        $this->as($employee)->postJson(self::URL.'/check-in')
            ->assertConflict()->assertJsonPath('message', 'You are on approved leave today.');
    }

    public function test_check_out_records_the_worked_time(): void
    {
        $employee = $this->employee();

        $this->at('2026-12-28 09:10');
        $this->as($employee)->postJson(self::URL.'/check-out')
            ->assertConflict()->assertJsonPath('message', 'You have not checked in today.');

        $this->as($employee)->postJson(self::URL.'/check-in')->assertCreated();

        $this->at('2026-12-28 18:40');
        $this->as($employee)->postJson(self::URL.'/check-out')
            ->assertOk()
            ->assertJsonPath('message', 'Checked out successfully.')
            ->assertJsonPath('data.check_out', '18:40')
            ->assertJsonPath('data.worked_minutes', 570)
            ->assertJsonPath('data.status', 'present');

        $this->as($employee)->postJson(self::URL.'/check-out')
            ->assertConflict()->assertJsonPath('message', 'You have already checked out today.');
    }

    public function test_under_four_hours_is_a_half_day(): void
    {
        $employee = $this->employee();
        $this->at('2026-12-28 09:45');
        $this->as($employee)->postJson(self::URL.'/check-in');
        $this->at('2026-12-28 13:00');

        $this->as($employee)->postJson(self::URL.'/check-out')
            ->assertOk()->assertJsonPath('data.worked_minutes', 195)->assertJsonPath('data.status', 'half_day');
    }

    public function test_a_user_without_employee_profile_cannot_check_in(): void
    {
        $this->as(User::factory()->hr()->create())->postJson(self::URL.'/check-in')
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Only users with an employee profile can record attendance.');
    }

    // Listing and summary

    public function test_each_role_sees_its_scope_and_filters_work(): void
    {
        $manager = $this->employee(RoleType::Manager);
        $member = $this->employee(manager: $manager);
        $outsider = $this->employee();

        foreach ([$manager, $member, $outsider] as $employee) {
            Attendance::factory()->on('2026-12-21')->create(['employee_id' => $employee->id]);
            Attendance::factory()->on('2026-12-22')->withStatus(AttendanceStatus::Late)->create(['employee_id' => $employee->id]);
        }

        $this->as($member)->getJson(self::URL)->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.date', '2026-12-22')
            ->assertJsonPath('data.0.employee.id', $member->id);

        $this->as($manager)->getJson(self::URL)->assertOk()->assertJsonCount(4, 'data');
        $this->as($manager)->getJson(self::URL."?employee_id={$outsider->id}")->assertOk()->assertJsonCount(0, 'data');

        $this->as(User::factory()->hr()->create())->getJson(self::URL.'?status=late&from=2026-12-22&to=2026-12-22')
            ->assertOk()->assertJsonCount(3, 'data')->assertJsonStructure(['data', 'links', 'meta']);
    }

    public function test_monthly_summary(): void
    {
        $this->at('2026-12-31 12:00');
        $employee = $this->employee();
        Attendance::factory()->on('2026-12-01')->create(['employee_id' => $employee->id, 'worked_minutes' => 540]);
        Attendance::factory()->on('2026-12-02')->withStatus(AttendanceStatus::Late)->create(['employee_id' => $employee->id, 'worked_minutes' => 480]);
        Attendance::factory()->on('2026-12-03')->withStatus(AttendanceStatus::HalfDay)->create(['employee_id' => $employee->id, 'worked_minutes' => 180]);
        Attendance::factory()->on('2026-12-04')->withStatus(AttendanceStatus::Absent)->create(['employee_id' => $employee->id, 'check_in' => null, 'check_out' => null, 'worked_minutes' => null]);
        Attendance::factory()->on('2026-11-30')->create(['employee_id' => $employee->id]); // other month

        $this->as($employee)->getJson(self::URL.'/summary')
            ->assertOk()
            ->assertJsonPath('data.employee_id', $employee->id)
            ->assertJsonPath('data.month', '2026-12')
            ->assertJsonPath('data.working_days', 23)
            ->assertJsonPath('data.days_recorded', 4)
            ->assertJsonPath('data.present', 1)
            ->assertJsonPath('data.late', 1)
            ->assertJsonPath('data.half_day', 1)
            ->assertJsonPath('data.absent', 1)
            ->assertJsonPath('data.on_leave', 0)
            ->assertJsonPath('data.worked_minutes', 1200)
            ->assertJsonPath('data.worked_hours', 20);

        $this->as($employee)->getJson(self::URL.'/summary?month=2026-11')->assertOk()->assertJsonPath('data.days_recorded', 1);
        $this->as($employee)->getJson(self::URL.'/summary?month=12-2026')->assertUnprocessable();
        $this->as($employee)->getJson(self::URL.'/summary?employee_id='.$this->employee()->id)->assertForbidden();
    }

    // Corrections

    public function test_hr_corrects_a_record_with_a_note(): void
    {
        $hr = $this->employee(RoleType::Hr);
        $record = Attendance::factory()->on('2026-12-21')->open('09:50:00')->withStatus(AttendanceStatus::Late)->create();

        $this->as($hr)->putJson(self::URL."/{$record->id}", ['check_in' => '09:20', 'check_out' => '18:20'])
            ->assertUnprocessable()->assertJsonValidationErrors('note');

        $this->as($hr)->putJson(self::URL."/{$record->id}", ['check_in' => '09:20', 'check_out' => '18:20', 'note' => 'Card reader was down.'])
            ->assertOk()
            ->assertJsonPath('message', 'Attendance corrected successfully.')
            ->assertJsonPath('data.check_in', '09:20')
            ->assertJsonPath('data.check_out', '18:20')
            ->assertJsonPath('data.worked_minutes', 540)
            ->assertJsonPath('data.status', 'present')
            ->assertJsonPath('data.note', 'Card reader was down.')
            ->assertJsonPath('data.corrected_by.id', $hr->user_id);
    }

    public function test_a_deleted_employees_record_can_still_be_corrected(): void
    {
        $record = Attendance::factory()->on('2026-12-21')->open('09:50:00')->create();
        $record->employee->delete();

        $this->as($this->employee(RoleType::Hr))
            ->putJson(self::URL."/{$record->id}", ['check_in' => '09:20', 'check_out' => '18:20', 'note' => 'Fixed before exit.'])
            ->assertOk()
            ->assertJsonPath('data.check_out', '18:20');
    }

    public function test_correction_rules(): void
    {
        $hr = User::factory()->hr()->create();
        $record = Attendance::factory()->on('2026-12-21')->create();

        $this->as($hr)->putJson(self::URL."/{$record->id}", ['check_in' => '18:00', 'check_out' => '09:00', 'note' => 'x'])
            ->assertUnprocessable()->assertJsonValidationErrors(['check_out' => 'Check-out must be after check-in.']);

        $this->as($hr)->putJson(self::URL."/{$record->id}", ['check_in' => null, 'note' => 'x'])
            ->assertUnprocessable()->assertJsonValidationErrors('check_in');

        $this->as($hr)->putJson(self::URL."/{$record->id}", ['check_in' => '9am', 'note' => 'x'])
            ->assertUnprocessable()->assertJsonValidationErrors('check_in');

        $this->as($hr)->putJson(self::URL."/{$record->id}", ['status' => 'absent', 'note' => 'Was not in.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'absent')
            ->assertJsonPath('data.check_in', null)
            ->assertJsonPath('data.worked_minutes', null);
    }

    public function test_who_may_correct(): void
    {
        $hr = $this->employee(RoleType::Hr);
        $ownRecord = Attendance::factory()->on('2026-12-21')->create(['employee_id' => $hr->id]);
        $otherHrRecord = Attendance::factory()->on('2026-12-21')->create(['employee_id' => $this->employee(RoleType::Hr)->id]);
        $employeeRecord = Attendance::factory()->on('2026-12-21')->create();
        $body = ['check_in' => '09:00', 'note' => 'Fix.'];

        $this->as($hr)->putJson(self::URL."/{$ownRecord->id}", $body)
            ->assertForbidden()->assertJsonPath('message', 'You cannot correct your own attendance.');
        $this->as($hr)->putJson(self::URL."/{$otherHrRecord->id}", $body)->assertForbidden();
        $this->as(User::factory()->admin()->create())->putJson(self::URL."/{$otherHrRecord->id}", $body)->assertOk();

        // No attendance.update permission by default.
        $this->as($this->employee(RoleType::Manager))->putJson(self::URL."/{$employeeRecord->id}", $body)->assertForbidden();
        $this->as($employeeRecord->employee)->putJson(self::URL."/{$employeeRecord->id}", $body)->assertForbidden();
    }

    // End of day

    public function test_mark_absent_closes_a_working_day(): void
    {
        $present = $this->employee();
        $onLeave = $this->employee();
        $absent = $this->employee();
        $this->employee()->update(['status' => EmployeeStatus::Terminated]);
        $this->employee()->update(['date_of_joining' => '2027-01-04']); // not joined yet
        $this->employee()->user->update(['is_active' => false]);

        Attendance::factory()->on('2026-12-28')->create(['employee_id' => $present->id]);
        LeaveRequest::factory()->between('2026-12-28', '2026-12-28', 1)->withStatus(LeaveStatus::Approved)
            ->create(['employee_id' => $onLeave->id]);

        $this->artisan('attendance:mark-absent', ['--date' => '2026-12-28'])
            ->expectsOutput('2026-12-28: 1 absent, 1 on leave.')
            ->assertSuccessful();

        $this->assertSame(AttendanceStatus::Absent, Attendance::where('employee_id', $absent->id)->first()->status);
        $this->assertSame(AttendanceStatus::OnLeave, Attendance::where('employee_id', $onLeave->id)->first()->status);
        $this->assertSame(AttendanceStatus::Present, Attendance::where('employee_id', $present->id)->first()->status);
        $this->assertDatabaseCount('attendances', 3);

        $this->artisan('attendance:mark-absent', ['--date' => '2026-12-28'])
            ->expectsOutput('2026-12-28: 0 absent, 0 on leave.');
        $this->assertDatabaseCount('attendances', 3);
    }

    public function test_mark_absent_skips_weekends_and_checks_the_date(): void
    {
        $this->employee();

        $this->artisan('attendance:mark-absent', ['--date' => '2026-12-26'])
            ->expectsOutput('2026-12-26 is not a working day; nothing marked.')
            ->assertSuccessful();
        $this->assertDatabaseCount('attendances', 0);

        $this->artisan('attendance:mark-absent', ['--date' => '28-12-2026'])->assertFailed();
    }

    public function test_mark_absent_can_run_on_the_queue(): void
    {
        Queue::fake();
        $this->at('2026-12-28 23:55');

        $this->artisan('attendance:mark-absent', ['--queue' => true])->assertSuccessful();

        Queue::assertPushed(MarkAbsentEmployeesJob::class, fn (MarkAbsentEmployeesJob $job) => $job->date === '2026-12-28');
    }

    public function test_the_job_marks_the_day(): void
    {
        $employee = $this->employee();

        (new MarkAbsentEmployeesJob('2026-12-28'))->handle(app(AttendanceService::class));

        $this->assertSame(AttendanceStatus::Absent, Attendance::where('employee_id', $employee->id)->first()->status);
    }

    public function test_guests_are_rejected(): void
    {
        $this->postJson(self::URL.'/check-in')->assertUnauthorized();
        $this->getJson(self::URL)->assertUnauthorized();
    }
}
