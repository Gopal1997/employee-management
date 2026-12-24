<?php

namespace App\Repositories\Eloquent;

use App\Models\Role;
use App\Repositories\Contracts\RoleRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class EloquentRoleRepository implements RoleRepositoryInterface
{
    public function allWithPermissions(): Collection
    {
        return Role::query()->with('permissions')->orderBy('id')->get();
    }

    public function syncPermissions(Role $role, array $permissionIds): Role
    {
        $role->permissions()->sync($permissionIds);

        return $role->load('permissions');
    }

    public function attachPermission(int $permissionId, array $roleIds): void
    {
        foreach (Role::query()->whereIn('id', $roleIds)->get() as $role) {
            $role->permissions()->syncWithoutDetaching([$permissionId]);
        }
    }

    public function idsForSlugs(array $slugs): array
    {
        return Role::query()->whereIn('slug', $slugs)->pluck('id')->all();
    }
}
