<?php

namespace Tests\Unit\Middleware;

use App\Enums\PermissionType;
use App\Enums\RoleType;
use App\Http\Middleware\EnsureUserHasPermission;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Tests\TestCase;

/**
 * Unit tests: the middleware alone, with in-memory users (no database, no HTTP).
 */
class EnsureUserHasPermissionTest extends TestCase
{
    /**
     * @param  list<string>  $keys
     */
    private function requestAs(?RoleType $role, array $keys = []): Request
    {
        $request = Request::create('/api/v1/anything');

        if ($role !== null) {
            $roleModel = new Role(['slug' => $role, 'name' => $role->label()]);
            $roleModel->setRelation('permissions', Permission::hydrate(array_map(fn ($key) => ['key' => $key], $keys)));
            $user = (new User)->setRelation('role', $roleModel);
            $request->setUserResolver(fn () => $user);
        }

        return $request;
    }

    private function handle(Request $request, string ...$permissions): Response
    {
        return (new EnsureUserHasPermission)->handle($request, fn () => new Response('passed'), ...$permissions);
    }

    public function test_allows_a_role_with_the_permission(): void
    {
        $response = $this->handle($this->requestAs(RoleType::Hr, ['employees.view']), 'employees.view');

        $this->assertSame('passed', $response->getContent());
    }

    public function test_blocks_a_role_without_the_permission(): void
    {
        $this->expectException(AccessDeniedHttpException::class);

        $this->handle($this->requestAs(RoleType::Hr, ['employees.view']), 'employees.delete');
    }

    public function test_needs_every_listed_permission(): void
    {
        $this->expectException(AccessDeniedHttpException::class);

        $this->handle($this->requestAs(RoleType::Hr, ['employees.view']), 'employees.view', 'employees.update');
    }

    public function test_admin_always_passes(): void
    {
        $response = $this->handle($this->requestAs(RoleType::Admin), 'employees.delete', 'employees.export');

        $this->assertSame('passed', $response->getContent());
    }

    public function test_no_user_is_401_not_403(): void
    {
        $this->expectException(AuthenticationException::class);

        $this->handle($this->requestAs(null), 'employees.view');
    }

    public function test_an_unknown_permission_on_a_route_fails_loudly(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->handle($this->requestAs(RoleType::Admin), 'employees.veiw');
    }

    public function test_using_builds_the_middleware_string(): void
    {
        $this->assertSame(
            'permission:employees.view,employees.update',
            EnsureUserHasPermission::using(PermissionType::EmployeesView, PermissionType::EmployeesUpdate),
        );
    }
}
