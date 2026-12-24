<?php

namespace App\Repositories\Eloquent;

use App\Models\Permission;
use App\Repositories\Contracts\PermissionRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class EloquentPermissionRepository implements PermissionRepositoryInterface
{
    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        return Permission::query()
            ->with('roles')
            ->when($filters['search'] ?? null, fn (Builder $q, string $search) => $q->where(
                fn (Builder $q) => $q->where('key', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"),
            ))
            ->when(isset($filters['is_system']), fn (Builder $q) => $q->where('is_system', (bool) $filters['is_system']))
            ->orderBy('key')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function create(array $data): Permission
    {
        return Permission::create($data);
    }

    public function update(Permission $permission, array $data): Permission
    {
        $permission->update($data);

        return $permission;
    }

    public function delete(Permission $permission): void
    {
        $permission->delete(); // role assignments go with it (cascade)
    }

    public function idsForKeys(array $keys): array
    {
        return Permission::query()->whereIn('key', $keys)->pluck('id', 'key')->all();
    }
}
