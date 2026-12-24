<?php

namespace App\Repositories\Contracts;

use App\Models\Department;
use Illuminate\Pagination\LengthAwarePaginator;

interface DepartmentRepositoryInterface
{
    /**
     * @param  array{search?: string|null, sort?: string|null, direction?: string|null}  $filters
     * @return LengthAwarePaginator<int, Department>
     */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator;

    /**
     * @param  array{name: string, code: string, description?: string|null}  $data
     */
    public function create(array $data): Department;

    /**
     * @param  array{name?: string, code?: string, description?: string|null}  $data
     */
    public function update(Department $department, array $data): Department;

    public function delete(Department $department): void;

    /**
     * True when the department still has (non-deleted) employees.
     */
    public function hasEmployees(Department $department): bool;

    /**
     * Department ids keyed by their (upper-case) code, e.g. ['ENG' => 1].
     *
     * @return array<string, int>
     */
    public function idsByCode(): array;
}
