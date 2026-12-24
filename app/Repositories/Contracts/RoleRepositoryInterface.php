<?php

namespace App\Repositories\Contracts;

use App\Models\Role;
use Illuminate\Database\Eloquent\Collection;

interface RoleRepositoryInterface
{
    /**
     * Every role with its permissions.
     *
     * @return Collection<int, Role>
     */
    public function allWithPermissions(): Collection;

    /**
     * Replace the role's permissions with exactly these ones.
     *
     * @param  list<int>  $permissionIds
     */
    public function syncPermissions(Role $role, array $permissionIds): Role;

    /**
     * Give these roles the permission (keeping its other roles).
     *
     * @param  list<int>  $roleIds
     */
    public function attachPermission(int $permissionId, array $roleIds): void;

    /**
     * Ids of the roles with these slugs.
     *
     * @param  list<string>  $slugs
     * @return list<int>
     */
    public function idsForSlugs(array $slugs): array;
}
