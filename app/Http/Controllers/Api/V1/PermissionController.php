<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Permission\IndexPermissionRequest;
use App\Http\Requests\Permission\StorePermissionRequest;
use App\Http\Requests\Permission\UpdatePermissionRequest;
use App\Http\Resources\BaseResourceCollection;
use App\Http\Resources\PermissionResource;
use App\Models\Permission;
use App\Services\PermissionService;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;

#[Group('Roles & Permissions', weight: 1)]
class PermissionController extends Controller
{
    public function __construct(
        private readonly PermissionService $permissionService,
    ) {}

    /**
     * List permissions
     *
     * Every permission with the roles that have it. System permissions are the ones
     * the API checks; custom ones are for the web app's own pages and buttons.
     */
    public function index(IndexPermissionRequest $request): BaseResourceCollection
    {
        return PermissionResource::collection($this->permissionService->list($request->validated()))
            ->withMessage('Permissions retrieved successfully.');
    }

    /**
     * Create a permission
     *
     * Adds a custom permission for the web app (e.g. `reports.view`), optionally
     * giving it to some roles straight away.
     */
    public function store(StorePermissionRequest $request): JsonResponse
    {
        return (new PermissionResource($this->permissionService->create($request->validated())))
            ->withMessage('Permission created successfully.')
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Show a permission
     */
    public function show(Permission $permission): PermissionResource
    {
        return (new PermissionResource($permission->load('roles')))
            ->withMessage('Permission retrieved successfully.');
    }

    /**
     * Update a permission
     *
     * Partial update. The key of a system permission cannot change (409).
     */
    #[Response(409, 'The key of a system permission cannot change', type: 'array{success: false, message: string}')]
    public function update(UpdatePermissionRequest $request, Permission $permission): PermissionResource
    {
        return (new PermissionResource($this->permissionService->update($permission, $request->validated())))
            ->withMessage('Permission updated successfully.');
    }

    /**
     * Delete a permission
     *
     * Only custom permissions; system permissions cannot be deleted (409).
     * The permission is removed from every role.
     */
    #[Response(409, 'System permissions cannot be deleted', type: 'array{success: false, message: string}')]
    public function destroy(Permission $permission): JsonResponse
    {
        $this->permissionService->delete($permission);

        return response()->json([
            'success' => true,
            'message' => 'Permission deleted successfully.',
        ]);
    }
}
