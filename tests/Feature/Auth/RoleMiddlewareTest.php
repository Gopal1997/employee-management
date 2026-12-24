<?php

namespace Tests\Feature\Auth;

use App\Enums\RoleType;
use App\Http\Middleware\EnsureUserHasRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RoleMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Test-only routes, each protected the way real module routes will be.
        Route::middleware(['api', 'auth:sanctum', 'active'])->prefix('api/v1/_test')->group(function () {
            Route::get('admin-only', fn () => ['ok' => true])->middleware('role:admin');
            Route::get('admin-or-hr', fn () => ['ok' => true])->middleware('role:admin,hr');
            Route::get('approvers', fn () => ['ok' => true])
                ->middleware(EnsureUserHasRole::using(RoleType::Admin, RoleType::Hr, RoleType::Manager));
        });
    }

    /**
     * Every role against every kind of protected route.
     *
     * @return array<string, array{string, RoleType, int}>
     */
    public static function accessMatrix(): array
    {
        return [
            'admin-only: admin allowed' => ['admin-only', RoleType::Admin, 200],
            'admin-only: hr blocked' => ['admin-only', RoleType::Hr, 403],
            'admin-only: manager blocked' => ['admin-only', RoleType::Manager, 403],
            'admin-only: employee blocked' => ['admin-only', RoleType::Employee, 403],

            'admin-or-hr: admin allowed' => ['admin-or-hr', RoleType::Admin, 200],
            'admin-or-hr: hr allowed' => ['admin-or-hr', RoleType::Hr, 200],
            'admin-or-hr: manager blocked' => ['admin-or-hr', RoleType::Manager, 403],
            'admin-or-hr: employee blocked' => ['admin-or-hr', RoleType::Employee, 403],

            'approvers: admin allowed' => ['approvers', RoleType::Admin, 200],
            'approvers: hr allowed' => ['approvers', RoleType::Hr, 200],
            'approvers: manager allowed' => ['approvers', RoleType::Manager, 200],
            'approvers: employee blocked' => ['approvers', RoleType::Employee, 403],
        ];
    }

    #[DataProvider('accessMatrix')]
    public function test_role_access_matrix(string $route, RoleType $role, int $expectedStatus): void
    {
        $user = User::factory()->withRole($role)->create();

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/v1/_test/{$route}")
            ->assertStatus($expectedStatus);
    }

    public function test_blocked_role_gets_the_standard_403_error_format(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum')
            ->getJson('/api/v1/_test/admin-only')
            ->assertForbidden()
            ->assertExactJson([
                'success' => false,
                'message' => 'You do not have permission to perform this action.',
            ]);
    }

    public function test_missing_token_returns_401_not_403(): void
    {
        $this->getJson('/api/v1/_test/admin-only')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.');
    }

    public function test_user_without_a_role_is_blocked(): void
    {
        $user = User::factory()->create(['role_id' => null]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/_test/approvers')
            ->assertForbidden();
    }

    public function test_user_deactivated_after_login_is_blocked_with_their_existing_token(): void
    {
        $user = User::factory()->admin()->create();
        $token = $user->createToken('api-token')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();

        $user->update(['is_active' => false]);
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/v1/auth/me')
            ->assertForbidden()
            ->assertJsonPath('message', 'Your account is inactive. Please contact HR.');

        $this->withToken($token)->getJson('/api/v1/_test/admin-only')->assertForbidden();
    }
}
