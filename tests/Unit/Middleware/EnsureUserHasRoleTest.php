<?php

namespace Tests\Unit\Middleware;

use App\Enums\RoleType;
use App\Http\Middleware\EnsureUserHasRole;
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
class EnsureUserHasRoleTest extends TestCase
{
    private function requestAs(?RoleType $role): Request
    {
        $request = Request::create('/api/v1/anything');

        if ($role !== null) {
            $user = (new User)->setRelation('role', new Role(['slug' => $role, 'name' => $role->label()]));
            $request->setUserResolver(fn () => $user);
        }

        return $request;
    }

    private function handle(Request $request, string ...$roles): Response
    {
        return (new EnsureUserHasRole)->handle($request, fn () => new Response('passed'), ...$roles);
    }

    public function test_allows_a_listed_role(): void
    {
        $response = $this->handle($this->requestAs(RoleType::Hr), 'admin', 'hr');

        $this->assertSame('passed', $response->getContent());
    }

    public function test_blocks_a_role_that_is_not_listed(): void
    {
        $this->expectException(AccessDeniedHttpException::class);

        $this->handle($this->requestAs(RoleType::Employee), 'admin', 'hr');
    }

    public function test_request_without_a_user_is_unauthenticated(): void
    {
        $this->expectException(AuthenticationException::class);

        $this->handle($this->requestAs(null), 'admin');
    }

    public function test_unknown_role_name_fails_loudly(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown role [boss]');

        $this->handle($this->requestAs(RoleType::Admin), 'boss');
    }

    public function test_middleware_without_roles_fails_loudly(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->handle($this->requestAs(RoleType::Admin));
    }

    public function test_using_builds_the_middleware_string(): void
    {
        $this->assertSame('role:admin,hr', EnsureUserHasRole::using(RoleType::Admin, RoleType::Hr));
    }
}
