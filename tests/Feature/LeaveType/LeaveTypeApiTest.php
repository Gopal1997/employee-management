<?php

namespace Tests\Feature\LeaveType;

use App\Enums\RoleType;
use App\Models\LeaveType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeaveTypeApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/leave-types';

    private function actingAsRole(RoleType $role): static
    {
        return $this->actingAs(User::factory()->withRole($role)->create(), 'sanctum');
    }

    public function test_every_role_can_list_and_view_leave_types(): void
    {
        $casual = LeaveType::factory()->create(['name' => 'Casual Leave', 'code' => 'CL', 'days_per_year' => 12]);
        LeaveType::factory()->unpaid()->create(['name' => 'Unpaid Leave', 'code' => 'UL']);

        foreach (RoleType::cases() as $role) {
            $this->actingAsRole($role)->getJson(self::URL)
                ->assertOk()
                ->assertJsonPath('message', 'Leave types retrieved successfully.')
                ->assertJsonCount(2, 'data')
                ->assertJsonPath('data.0.code', 'CL')
                ->assertJsonStructure(['data' => [['id', 'name', 'code', 'days_per_year', 'is_paid', 'description']], 'links', 'meta']);

            $this->actingAsRole($role)->getJson(self::URL."/{$casual->id}")
                ->assertOk()
                ->assertJsonPath('data.days_per_year', 12)
                ->assertJsonPath('data.is_paid', true);
        }
    }

    public function test_list_can_be_searched_and_filtered(): void
    {
        LeaveType::factory()->create(['name' => 'Sick Leave', 'code' => 'SL']);
        LeaveType::factory()->unpaid()->create(['name' => 'Unpaid Leave', 'code' => 'UL']);

        $this->actingAsRole(RoleType::Employee)->getJson(self::URL.'?search=sick')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'SL');
        $this->actingAsRole(RoleType::Employee)->getJson(self::URL.'?is_paid=0')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'UL');
    }

    public function test_admin_creates_a_leave_type(): void
    {
        $this->actingAsRole(RoleType::Admin)
            ->postJson(self::URL, ['name' => ' Maternity Leave ', 'code' => ' ml ', 'days_per_year' => 180])
            ->assertCreated()
            ->assertJsonPath('message', 'Leave type created successfully.')
            ->assertJsonPath('data.name', 'Maternity Leave')
            ->assertJsonPath('data.code', 'ML')
            ->assertJsonPath('data.days_per_year', 180)
            ->assertJsonPath('data.is_paid', true);
    }

    public function test_an_unpaid_leave_type_always_has_zero_days(): void
    {
        $this->actingAsRole(RoleType::Admin)
            ->postJson(self::URL, ['name' => 'Unpaid Leave', 'code' => 'UL', 'days_per_year' => 10, 'is_paid' => false])
            ->assertCreated()
            ->assertJsonPath('data.days_per_year', 0)
            ->assertJsonPath('data.is_paid', false);

        // The same when is_paid is sent as 0 instead of false.
        $this->actingAsRole(RoleType::Admin)
            ->postJson(self::URL, ['name' => 'Test Unpaid', 'code' => 'TU', 'days_per_year' => 30, 'is_paid' => 0])
            ->assertCreated()
            ->assertJsonPath('data.days_per_year', 0)
            ->assertJsonPath('data.is_paid', false);

        $paid = LeaveType::factory()->create(['days_per_year' => 12]);
        $this->actingAsRole(RoleType::Admin)->patchJson(self::URL."/{$paid->id}", ['is_paid' => false])
            ->assertOk()
            ->assertJsonPath('data.days_per_year', 0);
    }

    public function test_hr_manager_and_employee_cannot_change_leave_types(): void
    {
        $type = LeaveType::factory()->create();

        foreach ([RoleType::Hr, RoleType::Manager, RoleType::Employee] as $role) {
            $this->actingAsRole($role)->postJson(self::URL, ['name' => 'X', 'code' => 'X', 'days_per_year' => 1])->assertForbidden();
            $this->actingAsRole($role)->patchJson(self::URL."/{$type->id}", ['days_per_year' => 99])->assertForbidden();
            $this->actingAsRole($role)->deleteJson(self::URL."/{$type->id}")->assertForbidden();
        }
    }

    public function test_name_and_code_must_be_unique(): void
    {
        $existing = LeaveType::factory()->create(['name' => 'Casual Leave', 'code' => 'CL']);
        $other = LeaveType::factory()->create();

        $this->actingAsRole(RoleType::Admin)
            ->postJson(self::URL, ['name' => 'Casual Leave', 'code' => 'cl', 'days_per_year' => 5])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'code']);

        $this->actingAsRole(RoleType::Admin)->patchJson(self::URL."/{$other->id}", ['code' => 'CL'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);

        $this->actingAsRole(RoleType::Admin)->patchJson(self::URL."/{$existing->id}", ['code' => 'CL', 'days_per_year' => 10])
            ->assertOk()
            ->assertJsonPath('data.days_per_year', 10);
    }

    public function test_create_validates_the_input(): void
    {
        $this->actingAsRole(RoleType::Admin)->postJson(self::URL, [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'code', 'days_per_year']);

        $this->actingAsRole(RoleType::Admin)
            ->postJson(self::URL, ['name' => 'X', 'code' => 'A B', 'days_per_year' => 400, 'is_paid' => 'maybe'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code', 'days_per_year', 'is_paid']);
    }

    public function test_admin_deletes_a_leave_type(): void
    {
        $type = LeaveType::factory()->create();

        $this->actingAsRole(RoleType::Admin)->deleteJson(self::URL."/{$type->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Leave type deleted successfully.');

        $this->assertModelMissing($type);
        $this->actingAsRole(RoleType::Admin)->getJson(self::URL."/{$type->id}")->assertNotFound();
    }
}
