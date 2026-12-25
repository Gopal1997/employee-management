<?php

namespace Tests\Feature\Leave;

use App\Enums\EmployeeStatus;
use App\Enums\RoleType;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class LeaveBalanceApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/leave-balances';

    protected function setUp(): void
    {
        parent::setUp();

        config(['company.timezone' => 'Asia/Kolkata']);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00', 'Asia/Kolkata'));
        Mail::fake();
    }

    public function test_own_balances_for_every_leave_type(): void
    {
        $casual = LeaveType::factory()->create(['name' => 'Casual Leave', 'days_per_year' => 12]);
        $unpaid = LeaveType::factory()->unpaid()->create(['name' => 'Unpaid Leave']);
        $employee = Employee::factory()->create();
        LeaveBalance::factory()->create(['employee_id' => $employee->id, 'leave_type_id' => $casual->id, 'year' => 2026, 'allocated' => 12, 'used' => 3]);
        LeaveRequest::factory()->between('2026-12-10', '2026-12-11', 2)->create(['employee_id' => $employee->id, 'leave_type_id' => $casual->id]);

        $this->actingAs($employee->user, 'sanctum')->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('message', 'Leave balances retrieved successfully.')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.leave_type.id', $casual->id)
            ->assertJsonPath('data.0.year', 2026)
            ->assertJsonPath('data.0.allocated', 12)
            ->assertJsonPath('data.0.used', 3)
            ->assertJsonPath('data.0.pending', 2)
            ->assertJsonPath('data.0.remaining', 9)
            ->assertJsonPath('data.0.available', 7)
            ->assertJsonPath('data.1.leave_type.id', $unpaid->id)
            ->assertJsonPath('data.1.leave_type.is_paid', false)
            ->assertJsonPath('data.1.available', 0);
    }

    public function test_a_type_without_a_balance_row_shows_its_full_days_without_writing(): void
    {
        LeaveType::factory()->create(['days_per_year' => 15]);
        $employee = Employee::factory()->create();

        $this->actingAs($employee->user, 'sanctum')->getJson(self::URL.'?year=2027')
            ->assertOk()
            ->assertJsonPath('data.0.year', 2027)
            ->assertJsonPath('data.0.allocated', 15)
            ->assertJsonPath('data.0.available', 15);

        $this->assertDatabaseCount('leave_balances', 0);
    }

    public function test_scope_for_other_employees(): void
    {
        LeaveType::factory()->create();
        $manager = Employee::factory()->withRole(RoleType::Manager)->create();
        $member = Employee::factory()->managedBy($manager)->create();
        $outsider = Employee::factory()->create();

        $this->actingAs($manager->user, 'sanctum')->getJson(self::URL."?employee_id={$member->id}")->assertOk();
        $this->actingAs($manager->user, 'sanctum')->getJson(self::URL."?employee_id={$outsider->id}")->assertForbidden();
        $this->actingAs($member->user, 'sanctum')->getJson(self::URL."?employee_id={$manager->id}")->assertForbidden();
        $this->actingAs(User::factory()->hr()->create(), 'sanctum')->getJson(self::URL."?employee_id={$outsider->id}")->assertOk();
        $this->actingAs(User::factory()->hr()->create(), 'sanctum')->getJson(self::URL.'?employee_id=99999')->assertNotFound();
    }

    public function test_a_user_without_employee_profile_must_name_one(): void
    {
        $this->actingAs(User::factory()->hr()->create(), 'sanctum')->getJson(self::URL)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'You have no employee profile; pass employee_id.');
    }

    public function test_a_new_employee_gets_this_years_balances(): void
    {
        LeaveType::factory()->count(2)->create();

        $this->actingAs(User::factory()->hr()->create(), 'sanctum')->postJson('/api/v1/employees', [
            'name' => 'New Joiner',
            'email' => 'new.joiner@example.com',
            'department_id' => Department::factory()->create()->id,
            'designation' => 'Developer',
            'date_of_joining' => '2026-12-01',
            'salary' => 50000,
        ])->assertCreated();

        $employee = User::where('email', 'new.joiner@example.com')->first()->employee;
        $this->assertSame(2, LeaveBalance::where(['employee_id' => $employee->id, 'year' => 2026])->count());
    }

    public function test_the_allocate_command_creates_missing_balances_only(): void
    {
        LeaveType::factory()->count(2)->create();
        Employee::factory()->count(2)->create();
        Employee::factory()->create(['status' => EmployeeStatus::Terminated]);

        $this->artisan('leave:allocate', ['--year' => 2027])
            ->expectsOutput('Leave balances for 2027: 4 created.')
            ->assertSuccessful();

        $this->artisan('leave:allocate', ['--year' => 2027])
            ->expectsOutput('Leave balances for 2027: 0 created.')
            ->assertSuccessful();

        $this->assertSame(4, LeaveBalance::where('year', 2027)->count());
        $this->artisan('leave:allocate', ['--year' => 1900])->assertFailed();
    }
}
