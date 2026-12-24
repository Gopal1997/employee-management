<?php

namespace Tests\Feature\Permission;

use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class RolePermissionApiTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_admin_lists_the_roles_with_their_permissions(): void
    {
        $response = $this->actingAs($this->admin(), 'sanctum')->getJson('/api/v1/roles')
            ->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('data.0.slug', 'admin')
            ->assertJsonPath('data.0.has_all_permissions', true);

        $employee = collect($response->json('data'))->firstWhere('slug', 'employee');
        $this->assertSame(['departments.view'], $employee['permissions']);
    }

    public function test_admin_shows_a_role_by_slug(): void
    {
        $this->actingAs($this->admin(), 'sanctum')->getJson('/api/v1/roles/hr')
            ->assertOk()
            ->assertJsonPath('data.slug', 'hr')
            ->assertJsonPath('data.has_all_permissions', false)
            ->assertJsonPath('data.permissions', [
                'data-transfers.view', 'departments.view', 'employees.create',
                'employees.import', 'employees.update', 'employees.view',
            ]);

        $this->actingAs($this->admin(), 'sanctum')->getJson('/api/v1/roles/boss')->assertNotFound();
    }

    public function test_non_admins_cannot_see_or_change_roles(): void
    {
        $hr = User::factory()->hr()->create();

        $this->actingAs($hr, 'sanctum')->getJson('/api/v1/roles')->assertForbidden();
        $this->actingAs($hr, 'sanctum')
            ->putJson('/api/v1/roles/hr/permissions', ['permissions' => ['employees.export', 'employees.delete']])
            ->assertForbidden();
    }

    public function test_removing_a_permission_blocks_the_api_on_the_next_request(): void
    {
        $employee = User::factory()->create();
        Department::factory()->create();

        $this->actingAs($employee, 'sanctum')->getJson('/api/v1/departments')->assertOk();

        $this->actingAs($this->admin(), 'sanctum')
            ->putJson('/api/v1/roles/employee/permissions', ['permissions' => []])
            ->assertOk()
            ->assertJsonPath('message', 'Role permissions updated successfully.')
            ->assertJsonPath('data.permissions', []);

        $this->actingAs($employee->fresh(), 'sanctum')->getJson('/api/v1/departments')
            ->assertForbidden()
            ->assertJsonPath('message', 'You do not have permission to perform this action.');
    }

    public function test_granting_a_permission_opens_the_api(): void
    {
        Queue::fake();
        $hr = User::factory()->hr()->create();

        $this->actingAs($hr, 'sanctum')->postJson('/api/v1/employees/export')->assertForbidden();

        $hrPermissions = Role::where('slug', 'hr')->firstOrFail()->permissions->pluck('key')->all();
        $this->actingAs($this->admin(), 'sanctum')
            ->putJson('/api/v1/roles/hr/permissions', ['permissions' => [...$hrPermissions, 'employees.export']])
            ->assertOk();

        $this->actingAs($hr->fresh(), 'sanctum')->postJson('/api/v1/employees/export')->assertAccepted();
    }

    public function test_the_admin_role_cannot_be_changed(): void
    {
        $this->actingAs($this->admin(), 'sanctum')
            ->putJson('/api/v1/roles/admin/permissions', ['permissions' => []])
            ->assertConflict()
            ->assertJsonPath('message', 'The Admin role always has every permission; it cannot be changed.');
    }

    public function test_sync_validates_the_keys(): void
    {
        $this->actingAs($this->admin(), 'sanctum')->putJson('/api/v1/roles/hr/permissions', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['permissions']);

        $this->actingAs($this->admin(), 'sanctum')
            ->putJson('/api/v1/roles/hr/permissions', ['permissions' => ['employees.view', 'no.such']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['permissions.1']);
    }

    public function test_reseeding_keeps_the_admins_changes(): void
    {
        $employeeRole = Role::where('slug', 'employee')->firstOrFail();
        $employeeRole->permissions()->detach();
        Permission::where('key', 'employees.view')->update(['name' => 'Renamed by admin']);

        $this->seed(PermissionSeeder::class);

        $this->assertCount(0, $employeeRole->fresh()->permissions);
        $this->assertSame('Renamed by admin', Permission::where('key', 'employees.view')->value('name'));
    }
}
