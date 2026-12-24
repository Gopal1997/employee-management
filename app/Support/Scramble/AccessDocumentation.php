<?php

namespace App\Support\Scramble;

use App\Enums\PermissionType;
use App\Enums\RoleType;
use App\Http\Middleware\EnsureUserHasPermission;
use App\Http\Middleware\EnsureUserHasRole;
use Dedoc\Scramble\Extensions\OperationExtension;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\BooleanType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\RouteInfo;
use Illuminate\Support\Str;

/**
 * Documents access rules automatically, read from the real route middleware so
 * the docs cannot drift from the code:
 * - `permission:...` routes show "Required permission: ..." with its default roles,
 * - `role:...` routes show "Allowed roles: ...",
 * and both get a 403 response.
 */
class AccessDocumentation extends OperationExtension
{
    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        $lines = array_filter([
            $this->permissionLine($routeInfo),
            $this->roleLine($routeInfo),
        ]);

        if ($lines === []) {
            return;
        }

        $operation->description(trim(implode("\n\n", $lines)."\n\n".$operation->description));

        $operation->addResponse(
            Response::make(403)
                ->setDescription('You are not allowed to call this endpoint')
                ->setContent('application/json', Schema::fromType(
                    (new ObjectType)
                        ->addProperty('success', new BooleanType)
                        ->addProperty('message', new StringType)
                        ->setRequired(['success', 'message'])
                )),
        );
    }

    private function permissionLine(RouteInfo $routeInfo): ?string
    {
        $parameters = $this->middlewareParameters($routeInfo, EnsureUserHasPermission::ALIAS);

        if ($parameters === null) {
            return null;
        }

        $permissions = EnsureUserHasPermission::parsePermissions(...$parameters);
        $keys = implode(', ', array_map(fn (PermissionType $p) => "`{$p->value}`", $permissions));

        $defaults = array_unique(array_merge(['Admin'], ...array_map(
            fn (PermissionType $p) => array_map(fn (RoleType $role) => $role->label(), $p->defaultRoles()),
            $permissions,
        )));

        return "**Required permission:** {$keys}. Admin always has every permission; "
            .'by default also: '.implode(', ', array_slice($defaults, 1) ?: ['no other role']).'. '
            .'The Admin can change this with PUT /v1/roles/{role}/permissions.';
    }

    private function roleLine(RouteInfo $routeInfo): ?string
    {
        $parameters = $this->middlewareParameters($routeInfo, EnsureUserHasRole::ALIAS);

        if ($parameters === null) {
            return null;
        }

        $labels = implode(', ', array_map(fn (RoleType $role) => $role->label(), EnsureUserHasRole::parseRoles(...$parameters)));

        return "**Allowed roles:** {$labels}.";
    }

    /**
     * @return list<string>|null
     */
    private function middlewareParameters(RouteInfo $routeInfo, string $alias): ?array
    {
        $prefix = $alias.':';

        foreach ($routeInfo->route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && Str::startsWith($middleware, $prefix)) {
                return explode(',', Str::after($middleware, $prefix));
            }
        }

        return null;
    }
}
