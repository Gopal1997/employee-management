<?php

namespace App\Http\Middleware;

use App\Enums\PermissionType;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Permission-based access control at route level.
 *
 * Usage on a route: ->middleware('permission:employees.create'), or type-safe:
 * ->middleware(EnsureUserHasPermission::using(PermissionType::EmployeesCreate)).
 * With several permissions the user needs all of them. Admin always passes.
 * Which roles hold a permission is managed by the Admin via the API, so a change
 * takes effect on the next request.
 *
 * Record-level rules (e.g. whose employee record) stay in the Policies.
 */
class EnsureUserHasPermission
{
    public const ALIAS = 'permission';

    public static function using(PermissionType ...$permissions): string
    {
        if ($permissions === []) {
            throw new InvalidArgumentException('At least one permission is required.');
        }

        return self::ALIAS.':'.implode(',', array_map(fn (PermissionType $p) => $p->value, $permissions));
    }

    /**
     * Turn middleware parameters into system permissions. A route may only require
     * a system permission (a typo would otherwise lock the route for everyone).
     *
     * @return list<PermissionType>
     */
    public static function parsePermissions(string ...$permissions): array
    {
        if ($permissions === []) {
            throw new InvalidArgumentException('The permission middleware needs at least one permission, e.g. permission:employees.view.');
        }

        return array_map(
            fn (string $key) => PermissionType::tryFrom(trim($key))
                ?? throw new InvalidArgumentException("Unknown permission [{$key}] in permission middleware."),
            $permissions,
        );
    }

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $required = self::parsePermissions(...$permissions);
        $user = $request->user();

        if (! $user) {
            throw new AuthenticationException;
        }

        foreach ($required as $permission) {
            if (! $user->hasPermission($permission)) {
                throw new AccessDeniedHttpException('You do not have permission to perform this action.');
            }
        }

        return $next($request);
    }
}
