<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Repositories\Contracts\PermissionRepositoryInterface;
use App\Repositories\Contracts\RoleRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Manages permissions and which roles have them, and answers the web app's
 * "may this user do X?" questions.
 *
 * System permissions (PermissionType) are checked by the API itself: their key
 * cannot change and they cannot be deleted. Custom permissions are free-form
 * keys the web app uses for its own pages and buttons.
 */
class PermissionService
{
    public const DEFAULT_PER_PAGE = 50;

    public function __construct(
        private readonly PermissionRepositoryInterface $permissions,
        private readonly RoleRepositoryInterface $roles,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Permission>
     */
    public function list(array $filters): LengthAwarePaginator
    {
        return $this->permissions->paginate($filters, (int) ($filters['per_page'] ?? self::DEFAULT_PER_PAGE));
    }

    /**
     * Create a custom permission, optionally giving it to some roles straight away.
     *
     * @param  array{key: string, name: string, description?: string|null, roles?: list<string>}  $data
     */
    public function create(array $data): Permission
    {
        $permission = DB::transaction(function () use ($data) {
            $permission = $this->permissions->create(Arr::only($data, ['key', 'name', 'description']));

            if (! empty($data['roles'])) {
                $this->roles->attachPermission($permission->id, $this->roles->idsForSlugs($data['roles']));
            }

            return $permission;
        });

        return $permission->load('roles');
    }

    /**
     * @param  array{key?: string, name?: string, description?: string|null}  $data
     *
     * @throws BusinessException 409 when renaming the key of a system permission
     */
    public function update(Permission $permission, array $data): Permission
    {
        if ($permission->is_system && isset($data['key']) && $data['key'] !== $permission->key) {
            throw new BusinessException(
                'This is a system permission used by the API; its key cannot be changed.',
                Response::HTTP_CONFLICT,
            );
        }

        return $this->permissions->update($permission, $data)->load('roles');
    }

    /**
     * @throws BusinessException 409 for a system permission
     */
    public function delete(Permission $permission): void
    {
        if ($permission->is_system) {
            throw new BusinessException(
                'This is a system permission used by the API and cannot be deleted.',
                Response::HTTP_CONFLICT,
            );
        }

        $this->permissions->delete($permission);
    }

    /**
     * @return Collection<int, Role>
     */
    public function roles(): Collection
    {
        return $this->roles->allWithPermissions();
    }

    /**
     * Give a role exactly these permissions (keys not sent are removed).
     *
     * @param  list<string>  $keys  validated: each key exists
     *
     * @throws BusinessException 409 for the Admin role, which always has every permission
     */
    public function syncRolePermissions(Role $role, array $keys): Role
    {
        if ($role->isAdmin()) {
            throw new BusinessException(
                'The Admin role always has every permission; it cannot be changed.',
                Response::HTTP_CONFLICT,
            );
        }

        return $this->roles->syncPermissions($role, array_values($this->permissions->idsForKeys($keys)));
    }

    /**
     * Answer, for each key, whether the user has it. Unknown keys are simply false.
     *
     * @param  list<string>  $keys
     * @return array{allowed: bool, permissions: array<string, bool>}
     */
    public function check(User $user, array $keys): array
    {
        $result = [];

        foreach (array_unique($keys) as $key) {
            $result[$key] = $user->hasPermission($key);
        }

        return [
            'allowed' => ! in_array(false, $result, true),
            'permissions' => $result,
        ];
    }
}
