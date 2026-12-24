<?php

namespace App\Support\Scramble;

use App\Enums\RoleType;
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
 * Documents role-based access automatically: for every route with the `role`
 * middleware, the API docs show "Allowed roles: ..." and a 403 response.
 * The docs are read from the real middleware, so they cannot drift from the code.
 */
class RoleAccessDocumentation extends OperationExtension
{
    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        $roles = $this->allowedRoles($routeInfo);

        if ($roles === []) {
            return;
        }

        $labels = implode(', ', array_map(fn (RoleType $role) => $role->label(), $roles));
        $operation->description(trim("**Allowed roles:** {$labels}.\n\n".$operation->description));

        $operation->addResponse(
            Response::make(403)
                ->setDescription('Your role is not allowed to call this endpoint')
                ->setContent('application/json', Schema::fromType(
                    (new ObjectType)
                        ->addProperty('success', new BooleanType)
                        ->addProperty('message', new StringType)
                        ->setRequired(['success', 'message'])
                )),
        );
    }

    /**
     * @return list<RoleType>
     */
    private function allowedRoles(RouteInfo $routeInfo): array
    {
        $prefix = EnsureUserHasRole::ALIAS.':';

        foreach ($routeInfo->route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && Str::startsWith($middleware, $prefix)) {
                return EnsureUserHasRole::parseRoles(...explode(',', Str::after($middleware, $prefix)));
            }
        }

        return [];
    }
}
