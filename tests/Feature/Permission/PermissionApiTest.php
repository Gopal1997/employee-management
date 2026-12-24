<?php

namespace Tests\Feature\Permission;

use App\Enums\PermissionType;
use App\Enums\RoleType;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermissionApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/permissions';

    private function actingAsRole(RoleType $role): static
    {
        return $this->actingAs(User::factory()->withRole($role)->create(), 'sanctum');
    }

    public function test_admin_lists_every_system_permission_with_its_roles(): void
    {
        $response = $this->actingAsRole(RoleType::Admin)->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(count(PermissionType::cases()), 'data')
            ->assertJsonStructure(['data' => [['id', 'key', 'name', 'description', 'is_system', 'roles']], 'links', 'meta']);

        $departmentsView = collect($response->json('data'))->firstWhere('key', 'departments.view');
        $this->assertTrue($departmentsView['is_system']);
        $this->assertSame(['employee', 'hr', 'manager'], $departmentsView['roles']);
    }

    public function test_list_can_be_searched_and_filtered(): void
    {
        Permission::factory()->create(['key' => 'reports.view', 'name' => 'View reports']);

        $this->actingAsRole(RoleType::Admin)->getJson(self::URL.'?search=reports')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.key', 'reports.view');

        $this->actingAsRole(RoleType::Admin)->getJson(self::URL.'?is_system=0')
            ->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_only_admin_can_manage_permissions(): void
    {
        $permission = Permission::factory()->create();

        foreach ([RoleType::Hr, RoleType::Manager, RoleType::Employee] as $role) {
            $this->actingAsRole($role)->getJson(self::URL)->assertForbidden();
            $this->actingAsRole($role)->postJson(self::URL, ['key' => 'x.view', 'name' => 'X'])->assertForbidden();
            $this->actingAsRole($role)->deleteJson(self::URL."/{$permission->id}")->assertForbidden();
        }
    }

    public function test_guests_cannot_manage_permissions(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        $this->getJson('/api/v1/roles')->assertUnauthorized();
    }

    public function test_admin_creates_a_custom_permission_for_some_roles(): void
    {
        $this->actingAsRole(RoleType::Admin)
            ->postJson(self::URL, [
                'key' => ' Reports.View ',
                'name' => 'View reports',
                'description' => 'Open the reports page.',
                'roles' => ['hr', 'manager'],
            ])
            ->assertCreated()
            ->assertJsonPath('message', 'Permission created successfully.')
            ->assertJsonPath('data.key', 'reports.view')
            ->assertJsonPath('data.is_system', false)
            ->assertJsonPath('data.roles', ['hr', 'manager']);

        // The web app can use it straight away.
        $hr = User::factory()->hr()->create();
        $this->actingAs($hr, 'sanctum')->postJson('/api/v1/auth/check', ['permissions' => ['reports.view']])
            ->assertJsonPath('data.allowed', true);
    }

    public function test_create_validates_the_key(): void
    {
        $this->actingAsRole(RoleType::Admin)->postJson(self::URL, [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['key', 'name']);

        foreach (['reports', 'Reports view', 'reports..view', '1reports.view', 'employees.view'] as $badKey) {
            $this->actingAsRole(RoleType::Admin)->postJson(self::URL, ['key' => $badKey, 'name' => 'X'])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['key']);
        }

        $this->actingAsRole(RoleType::Admin)->postJson(self::URL, ['key' => 'a.b', 'name' => 'X', 'roles' => ['boss']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['roles.0']);
    }

    public function test_admin_updates_a_custom_permission_key_and_name(): void
    {
        $permission = Permission::factory()->create(['key' => 'reports.view']);

        $this->actingAsRole(RoleType::Admin)
            ->patchJson(self::URL."/{$permission->id}", ['key' => 'reports.read', 'name' => 'Read reports'])
            ->assertOk()
            ->assertJsonPath('data.key', 'reports.read')
            ->assertJsonPath('data.name', 'Read reports');
    }

    public function test_a_system_permission_keeps_its_key_but_can_be_renamed(): void
    {
        $system = Permission::where('key', 'employees.view')->firstOrFail();

        $this->actingAsRole(RoleType::Admin)->patchJson(self::URL."/{$system->id}", ['key' => 'staff.view'])
            ->assertConflict()
            ->assertJsonPath('success', false);

        $this->actingAsRole(RoleType::Admin)->patchJson(self::URL."/{$system->id}", ['name' => 'See staff'])
            ->assertOk()
            ->assertJsonPath('data.name', 'See staff')
            ->assertJsonPath('data.key', 'employees.view');
    }

    public function test_admin_deletes_a_custom_permission_but_not_a_system_one(): void
    {
        $custom = Permission::factory()->create();
        $system = Permission::where('key', 'departments.view')->firstOrFail();

        $this->actingAsRole(RoleType::Admin)->deleteJson(self::URL."/{$custom->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Permission deleted successfully.');
        $this->assertModelMissing($custom);

        $this->actingAsRole(RoleType::Admin)->deleteJson(self::URL."/{$system->id}")
            ->assertConflict();
        $this->assertModelExists($system);
    }

    public function test_missing_permission_returns_404(): void
    {
        $this->actingAsRole(RoleType::Admin)->getJson(self::URL.'/9999')
            ->assertNotFound()
            ->assertJsonPath('message', 'Resource not found.');
    }
}
