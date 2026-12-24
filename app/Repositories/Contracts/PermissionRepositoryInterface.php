<?php

namespace App\Repositories\Contracts;

use App\Models\Permission;
use Illuminate\Pagination\LengthAwarePaginator;

interface PermissionRepositoryInterface
{
    /**
     * @param  array{search?: string|null, is_system?: bool|null}  $filters
     * @return LengthAwarePaginator<int, Permission>
     */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator;

    /**
     * @param  array{key: string, name: string, description?: string|null}  $data
     */
    public function create(array $data): Permission;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Permission $permission, array $data): Permission;

    public function delete(Permission $permission): void;

    /**
     * Ids of the permissions with these keys, keyed by key.
     *
     * @param  list<string>  $keys
     * @return array<string, int>
     */
    public function idsForKeys(array $keys): array;
}
