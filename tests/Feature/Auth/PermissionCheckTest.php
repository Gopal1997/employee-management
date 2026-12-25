<?php

namespace Tests\Feature\Auth;

use App\Enums\PermissionType;
use App\Enums\RoleType;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The endpoints the web app uses to decide what the user may open.
 */
class PermissionCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_gets_their_role_permissions(): void
    {
        $this->actingAs(User::factory()->manager()->create(), 'sanctum')
            ->getJson('/api/v1/auth/permissions')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.role', 'manager')
            ->assertJsonPath('data.has_all_permissions', false)
            ->assertJsonPath('data.permissions', $this->defaultPermissionKeys(RoleType::Manager));
    }

    public function test_admin_gets_every_permission_including_custom_ones(): void
    {
        Permission::factory()->create(['key' => 'reports.view']);

        $permissions = $this->actingAs(User::factory()->admin()->create(), 'sanctum')
            ->getJson('/api/v1/auth/permissions')
            ->assertOk()
            ->assertJsonPath('data.has_all_permissions', true)
            ->json('data.permissions');

        $this->assertCount(count(PermissionType::cases()) + 1, $permissions);
        $this->assertContains('reports.view', $permissions);
    }

    public function test_check_answers_each_key_and_overall(): void
    {
        $hr = User::factory()->hr()->create();

        $this->actingAs($hr, 'sanctum')
            ->postJson('/api/v1/auth/check', ['permissions' => ['employees.view', 'employees.create']])
            ->assertOk()
            ->assertJsonPath('message', 'Access granted.')
            ->assertJsonPath('data.allowed', true)
            ->assertJsonPath('data.permissions', ['employees.view' => true, 'employees.create' => true]);

        $this->actingAs($hr, 'sanctum')
            ->postJson('/api/v1/auth/check', ['permissions' => ['employees.view', 'employees.delete', 'unknown.key']])
            ->assertOk()
            ->assertJsonPath('message', 'Access denied.')
            ->assertJsonPath('data.allowed', false)
            ->assertJsonPath('data.permissions', ['employees.view' => true, 'employees.delete' => false, 'unknown.key' => false]);
    }

    public function test_check_validates_its_input(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')->postJson('/api/v1/auth/check', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['permissions']);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/auth/check', ['permissions' => array_fill(0, 51, 'a.b')])
            ->assertUnprocessable();
    }

    public function test_a_user_without_a_role_has_no_permissions(): void
    {
        $user = User::factory()->create(['role_id' => null]);

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/auth/permissions')
            ->assertOk()
            ->assertJsonPath('data.role', null)
            ->assertJsonPath('data.permissions', []);
    }

    public function test_me_includes_the_permissions(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum')->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.permissions', $this->defaultPermissionKeys(RoleType::Employee));
    }

    public function test_guests_cannot_check(): void
    {
        $this->getJson('/api/v1/auth/permissions')->assertUnauthorized();
        $this->postJson('/api/v1/auth/check', ['permissions' => ['a.b']])->assertUnauthorized();
    }
}
