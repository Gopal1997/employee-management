<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Permission\SyncRolePermissionsRequest;
use App\Http\Resources\BaseResourceCollection;
use App\Http\Resources\RoleResource;
use App\Models\Role;
use App\Services\PermissionService;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response;

#[Group('Roles & Permissions', weight: 1)]
class RoleController extends Controller
{
    public function __construct(
        private readonly PermissionService $permissionService,
    ) {}

    /**
     * List roles
     *
     * The four roles with their permission keys. Roles themselves are fixed.
     */
    public function index(): BaseResourceCollection
    {
        return RoleResource::collection($this->permissionService->roles())
            ->withMessage('Roles retrieved successfully.');
    }

    /**
     * Show a role
     *
     * By slug: admin, hr, manager or employee.
     */
    public function show(Role $role): RoleResource
    {
        return (new RoleResource($role->load('permissions')))
            ->withMessage('Role retrieved successfully.');
    }

    /**
     * Set a role's permissions
     *
     * Replaces the role's permissions with exactly the keys sent. Takes effect on
     * the next request of every user with that role, in the API and the web app.
     * The Admin role cannot be changed: it always has every permission (409).
     */
    #[Response(409, 'The Admin role cannot be changed', type: 'array{success: false, message: string}')]
    public function updatePermissions(SyncRolePermissionsRequest $request, Role $role): RoleResource
    {
        $role = $this->permissionService->syncRolePermissions($role, $request->validated('permissions'));

        return (new RoleResource($role))->withMessage('Role permissions updated successfully.');
    }
}
