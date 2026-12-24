<?php

namespace App\Http\Middleware;

use App\Enums\RoleType;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Role-based access control at route level.
 *
 * Usage on a route: ->middleware('role:admin,hr'), or type-safe:
 * ->middleware(EnsureUserHasRole::using(RoleType::Admin, RoleType::Hr)).
 * Lets the request through only when the logged-in user has one of the listed roles.
 *
 * Record-level rules (e.g. a manager may see only their own team) are handled
 * by Policies, not here.
 */
class EnsureUserHasRole
{
    public const ALIAS = 'role';

    /**
     * Build the middleware string for the given roles, e.g. "role:admin,hr".
     */
    public static function using(RoleType ...$roles): string
    {
        if ($roles === []) {
            throw new InvalidArgumentException('At least one role is required.');
        }

        return self::ALIAS.':'.implode(',', array_map(fn (RoleType $role) => $role->value, $roles));
    }

    /**
     * Turn middleware parameters ("admin", "hr") into role enums.
     * An unknown role name is a programming mistake, so it fails loudly.
     *
     * @return list<RoleType>
     */
    public static function parseRoles(string ...$roles): array
    {
        if ($roles === []) {
            throw new InvalidArgumentException('The role middleware needs at least one role, e.g. role:admin.');
        }

        return array_map(
            fn (string $role) => RoleType::tryFrom(trim($role))
                ?? throw new InvalidArgumentException("Unknown role [{$role}] in role middleware."),
            $roles,
        );
    }

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $allowed = self::parseRoles(...$roles);
        $user = $request->user();

        if (! $user) {
            // Not logged in is 401, not 403.
            throw new AuthenticationException;
        }

        if (! $user->hasRole(...$allowed)) {
            throw new AccessDeniedHttpException('You do not have permission to perform this action.');
        }

        return $next($request);
    }
}
