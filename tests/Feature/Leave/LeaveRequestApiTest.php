<?php

namespace Tests\Feature\Leave;

use App\Enums\LeaveStatus;
use App\Enums\RoleType;
use App\Mail\LeaveRequestReviewedMail;
use App\Mail\LeaveRequestSubmittedMail;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * "Today" is Tuesday 1 December 2026, 10:00 in the office (Asia/Kolkata).
 * 10 Dec is a Thursday, 12-13 Dec a weekend.
 */
class LeaveRequestApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/leave-requests';

    private LeaveType $casual;

    protected function setUp(): void
    {
        parent::setUp();

        config(['company.timezone' => 'Asia/Kolkata', 'company.weekend_days' => [6, 7]]);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00', 'Asia/Kolkata'));
        Mail::fake();

        $this->casual = LeaveType::factory()->create(['name' => 'Casual Leave', 'code' => 'CL', 'days_per_year' => 12]);
    }

    private function employee(RoleType $role = RoleType::Employee, ?Employee $manager = null): Employee
    {
        $factory = Employee::factory()->withRole($role);

        return ($manager ? $factory->managedBy($manager) : $factory)->create();
    }

    private function as(Employee|User $who): static
    {
        return $this->actingAs($who instanceof Employee ? $who->user : $who, 'sanctum');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'leave_type_id' => $this->casual->id,
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-14',
            'reason' => 'Family function.',
            ...$overrides,
        ];
    }

    private function pendingRequest(Employee $employee, int $days = 3, ?LeaveType $type = null): LeaveRequest
    {
        return LeaveRequest::factory()
            ->between('2026-12-10', '2026-12-14', $days)
            ->create(['employee_id' => $employee->id, 'leave_type_id' => ($type ?? $this->casual)->id]);
    }

    private function balance(Employee $employee, ?LeaveType $type = null): ?LeaveBalance
    {
        return LeaveBalance::where(['employee_id' => $employee->id, 'leave_type_id' => ($type ?? $this->casual)->id, 'year' => 2026])->first();
    }

    // Applying

    public function test_an_employee_applies_and_only_working_days_are_counted(): void
    {
        $manager = $this->employee(RoleType::Manager);
        $employee = $this->employee(manager: $manager);
        Holiday::factory()->on('2026-12-11')->create();

        $this->as($employee)->postJson(self::URL, $this->payload())
            ->assertCreated()
            ->assertJsonPath('message', 'Leave request submitted successfully.')
            ->assertJsonPath('data.employee.id', $employee->id)
            ->assertJsonPath('data.leave_type.code', 'CL')
            ->assertJsonPath('data.start_date', '2026-12-10')
            ->assertJsonPath('data.end_date', '2026-12-14')
            ->assertJsonPath('data.total_days', 2) // Thu 10, Mon 14 (Fri 11 holiday, weekend free)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.reviewer', null);

        Mail::assertSent(LeaveRequestSubmittedMail::class, fn ($mail) => $mail->hasTo($manager->user->email));
        $this->assertSame(0, $this->balance($employee)->used, 'Applying does not use the balance.');
    }

    public function test_without_a_manager_hr_is_emailed(): void
    {
        $hr = User::factory()->hr()->create();
        $employee = $this->employee();

        $this->as($employee)->postJson(self::URL, $this->payload())->assertCreated();

        Mail::assertSent(LeaveRequestSubmittedMail::class, fn ($mail) => $mail->hasTo($hr->email));
    }

    public function test_dates_are_validated(): void
    {
        $employee = $this->employee();

        $this->as($employee)->postJson(self::URL, $this->payload(['start_date' => '2026-11-30', 'end_date' => '2026-12-01']))
            ->assertUnprocessable()->assertJsonValidationErrors(['start_date' => 'The start date cannot be in the past.']);

        $this->as($employee)->postJson(self::URL, $this->payload(['end_date' => '2026-12-09']))
            ->assertUnprocessable()->assertJsonValidationErrors('end_date');

        $this->as($employee)->postJson(self::URL, $this->payload(['start_date' => '2026-12-28', 'end_date' => '2027-01-04']))
            ->assertUnprocessable()->assertJsonValidationErrors(['end_date' => 'A leave request cannot span two years; split it into two requests.']);

        $this->as($employee)->postJson(self::URL, $this->payload(['leave_type_id' => 999, 'reason' => '']))
            ->assertUnprocessable()->assertJsonValidationErrors(['leave_type_id', 'reason']);
    }

    public function test_today_is_allowed_as_start_date(): void
    {
        $this->as($this->employee())->postJson(self::URL, $this->payload(['start_date' => '2026-12-01', 'end_date' => '2026-12-01']))
            ->assertCreated()->assertJsonPath('data.total_days', 1);
    }

    public function test_a_range_without_working_days_is_rejected(): void
    {
        $this->as($this->employee())->postJson(self::URL, $this->payload(['start_date' => '2026-12-12', 'end_date' => '2026-12-13']))
            ->assertUnprocessable()->assertJsonValidationErrors('start_date');
    }

    public function test_overlapping_leave_is_a_conflict(): void
    {
        $employee = $this->employee();
        $this->pendingRequest($employee);

        $this->as($employee)->postJson(self::URL, $this->payload(['start_date' => '2026-12-14', 'end_date' => '2026-12-15']))
            ->assertConflict()
            ->assertJsonPath('message', 'You already have leave requested or approved on some of these dates.');
    }

    public function test_cancelled_or_rejected_leave_does_not_block_the_dates(): void
    {
        $employee = $this->employee();
        LeaveRequest::factory()->between('2026-12-10', '2026-12-14', 3)->withStatus(LeaveStatus::Cancelled)
            ->create(['employee_id' => $employee->id, 'leave_type_id' => $this->casual->id]);

        $this->as($employee)->postJson(self::URL, $this->payload())->assertCreated();
    }

    public function test_paid_leave_needs_enough_balance_counting_pending_days(): void
    {
        $type = LeaveType::factory()->create(['days_per_year' => 4]);
        $employee = $this->employee();

        $this->as($employee)->postJson(self::URL, $this->payload(['leave_type_id' => $type->id, 'start_date' => '2026-12-07', 'end_date' => '2026-12-11']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['leave_type_id' => "Not enough {$type->name} balance: 5 day(s) requested, 4 available."]);

        $this->as($employee)->postJson(self::URL, $this->payload(['leave_type_id' => $type->id, 'start_date' => '2026-12-07', 'end_date' => '2026-12-09']))
            ->assertCreated();

        // 4 - 3 pending = 1 available.
        $this->as($employee)->postJson(self::URL, $this->payload(['leave_type_id' => $type->id, 'start_date' => '2026-12-14', 'end_date' => '2026-12-15']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['leave_type_id' => "Not enough {$type->name} balance: 2 day(s) requested, 1 available."]);
    }

    public function test_unpaid_leave_needs_no_balance(): void
    {
        $unpaid = LeaveType::factory()->unpaid()->create();

        $this->as($this->employee())->postJson(self::URL, $this->payload(['leave_type_id' => $unpaid->id, 'start_date' => '2026-12-07', 'end_date' => '2026-12-18']))
            ->assertCreated()->assertJsonPath('data.total_days', 10);
    }

    public function test_a_user_without_employee_profile_cannot_apply(): void
    {
        $this->as(User::factory()->hr()->create())->postJson(self::URL, $this->payload())
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Only users with an employee profile can apply for leave.');
    }

    // Reviewing

    public function test_the_manager_approves_and_the_balance_is_used(): void
    {
        $manager = $this->employee(RoleType::Manager);
        $employee = $this->employee(manager: $manager);
        $request = $this->pendingRequest($employee);

        $this->as($manager)->patchJson(self::URL."/{$request->id}/approve", ['review_note' => 'Enjoy.'])
            ->assertOk()
            ->assertJsonPath('message', 'Leave request approved successfully.')
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.reviewer.id', $manager->user_id)
            ->assertJsonPath('data.review_note', 'Enjoy.');

        $this->assertSame(3, $this->balance($employee)->used);
        $this->assertSame(12, $this->balance($employee)->allocated);
        Mail::assertSent(LeaveRequestReviewedMail::class, fn ($mail) => $mail->hasTo($employee->user->email));
    }

    public function test_rejecting_needs_a_note_and_leaves_the_balance_alone(): void
    {
        $manager = $this->employee(RoleType::Manager);
        $request = $this->pendingRequest($this->employee(manager: $manager));

        $this->as($manager)->patchJson(self::URL."/{$request->id}/reject")
            ->assertUnprocessable()->assertJsonValidationErrors('review_note');

        $this->as($manager)->patchJson(self::URL."/{$request->id}/reject", ['review_note' => 'Release week.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.review_note', 'Release week.');

        $this->assertSame(0, (int) $this->balance($request->employee)?->used);
        Mail::assertSent(LeaveRequestReviewedMail::class);
    }

    public function test_nobody_reviews_their_own_request(): void
    {
        $manager = $this->employee(RoleType::Manager);
        $request = $this->pendingRequest($manager);

        $this->as($manager)->patchJson(self::URL."/{$request->id}/approve")
            ->assertForbidden()
            ->assertJsonPath('message', 'You cannot approve or reject your own leave request.');
    }

    public function test_a_manager_cannot_review_another_team(): void
    {
        $request = $this->pendingRequest($this->employee(manager: $this->employee(RoleType::Manager)));

        $this->as($this->employee(RoleType::Manager))->patchJson(self::URL."/{$request->id}/approve")
            ->assertForbidden()
            ->assertJsonPath('message', 'You can only review leave requests of your own team.');
    }

    public function test_an_employee_cannot_review(): void
    {
        $request = $this->pendingRequest($this->employee());

        $this->as($this->employee())->patchJson(self::URL."/{$request->id}/approve")->assertForbidden();
    }

    public function test_hr_reviews_anyone(): void
    {
        $request = $this->pendingRequest($this->employee(manager: $this->employee(RoleType::Manager)));

        $this->as(User::factory()->hr()->create())->patchJson(self::URL."/{$request->id}/approve")
            ->assertOk()->assertJsonPath('data.status', 'approved');
    }

    public function test_only_pending_requests_can_be_reviewed(): void
    {
        $hr = User::factory()->hr()->create();
        $request = $this->pendingRequest($this->employee());

        $this->as($hr)->patchJson(self::URL."/{$request->id}/approve")->assertOk();

        $this->as($hr)->patchJson(self::URL."/{$request->id}/reject", ['review_note' => 'No.'])
            ->assertConflict()
            ->assertJsonPath('message', 'Only pending leave requests can be rejected; this one is approved.');
        $this->assertSame(3, $this->balance($request->employee)->used, 'Not deducted twice.');
    }

    public function test_approved_unpaid_leave_is_counted_as_used(): void
    {
        $unpaid = LeaveType::factory()->unpaid()->create();
        $employee = $this->employee();
        $request = $this->pendingRequest($employee, 3, $unpaid);

        $this->as(User::factory()->hr()->create())->patchJson(self::URL."/{$request->id}/approve")->assertOk();

        $this->assertSame(3, $this->balance($employee, $unpaid)->used);
        $this->assertSame(0, $this->balance($employee, $unpaid)->allocated);
    }

    public function test_approving_fails_when_the_balance_was_used_up_meanwhile(): void
    {
        $employee = $this->employee();
        $request = $this->pendingRequest($employee, 3);
        LeaveBalance::factory()->create(['employee_id' => $employee->id, 'leave_type_id' => $this->casual->id, 'year' => 2026, 'allocated' => 12, 'used' => 10]);

        $this->as(User::factory()->hr()->create())->patchJson(self::URL."/{$request->id}/approve")
            ->assertUnprocessable()->assertJsonValidationErrors('leave_type_id');
        $this->assertSame(LeaveStatus::Pending, $request->fresh()->status);
    }

    // Cancelling

    public function test_the_applicant_cancels_a_pending_request(): void
    {
        $employee = $this->employee();
        $request = $this->pendingRequest($employee);

        $this->as($this->employee())->patchJson(self::URL."/{$request->id}/cancel")
            ->assertForbidden()->assertJsonPath('message', 'You can only cancel your own leave requests.');

        $this->as($employee)->patchJson(self::URL."/{$request->id}/cancel")
            ->assertOk()->assertJsonPath('data.status', 'cancelled');

        $this->as($employee)->patchJson(self::URL."/{$request->id}/cancel")->assertConflict();
    }

    public function test_an_approved_request_cannot_be_cancelled(): void
    {
        $employee = $this->employee();
        $request = LeaveRequest::factory()->withStatus(LeaveStatus::Approved)
            ->create(['employee_id' => $employee->id, 'leave_type_id' => $this->casual->id]);

        $this->as($employee)->patchJson(self::URL."/{$request->id}/cancel")
            ->assertConflict()
            ->assertJsonPath('message', 'Only pending leave requests can be cancelled; this one is approved.');
    }

    // Listing and scope

    public function test_each_role_sees_its_scope(): void
    {
        $manager = $this->employee(RoleType::Manager);
        $member = $this->employee(manager: $manager);
        $outsider = $this->employee();
        $this->pendingRequest($manager);
        $this->pendingRequest($member);
        $this->pendingRequest($outsider);

        $this->as($member)->getJson(self::URL)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.employee.id', $member->id);

        $this->as($manager)->getJson(self::URL)->assertOk()->assertJsonCount(2, 'data');

        $this->as(User::factory()->hr()->create())->getJson(self::URL)->assertOk()
            ->assertJsonCount(3, 'data')->assertJsonStructure(['data', 'links', 'meta']);

        $this->as($member)->getJson(self::URL.'/'.$outsider->leaveRequests()->first()->id)->assertForbidden();
        $this->as($manager)->getJson(self::URL.'/'.$member->leaveRequests()->first()->id)->assertOk();
    }

    public function test_a_deleted_employees_requests_stay_readable(): void
    {
        $employee = $this->employee();
        $request = $this->pendingRequest($employee);
        $employee->delete();
        $hr = User::factory()->hr()->create();

        $this->as($hr)->getJson(self::URL."/{$request->id}")
            ->assertOk()
            ->assertJsonPath('data.employee.id', $employee->id);

        $this->as($hr)->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.0.employee.id', $employee->id);
    }

    public function test_the_list_filters(): void
    {
        $employee = $this->employee();
        $this->pendingRequest($employee);
        LeaveRequest::factory()->between('2026-12-21', '2026-12-21', 1)->withStatus(LeaveStatus::Approved)
            ->create(['employee_id' => $employee->id, 'leave_type_id' => $this->casual->id]);

        $this->as($employee)->getJson(self::URL.'?status=approved')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.start_date', '2026-12-21');

        $this->as($employee)->getJson(self::URL.'?from=2026-12-15&to=2026-12-31')->assertOk()->assertJsonCount(1, 'data');

        $this->as($employee)->getJson(self::URL.'?status=maybe')->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_a_used_leave_type_cannot_be_deleted(): void
    {
        $this->pendingRequest($this->employee());

        $this->as(User::factory()->admin()->create())->deleteJson("/api/v1/leave-types/{$this->casual->id}")
            ->assertConflict()
            ->assertJsonPath('message', 'This leave type has been used in leave requests and cannot be deleted.');
    }

    public function test_guests_are_rejected(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        $this->postJson(self::URL, $this->payload())->assertUnauthorized();
    }
}
