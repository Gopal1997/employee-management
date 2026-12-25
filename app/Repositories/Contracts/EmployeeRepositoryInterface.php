<?php

namespace App\Repositories\Contracts;

use App\Models\Employee;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\LazyCollection;

interface EmployeeRepositoryInterface
{
    /**
     * "team_of" (set by the service, never by the client) limits the list to that
     * manager's team plus the manager themself.
     *
     * @param  array<string, mixed>  $filters  search, department_id, status, manager_id, sort, direction, team_of
     * @return LengthAwarePaginator<int, Employee>
     */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator;

    /**
     * Stream employees for an export, in chunks, with their relations loaded.
     *
     * @param  array{department_id?: int|null, status?: string|null}  $filters
     * @return LazyCollection<int, Employee>
     */
    public function lazyForExport(array $filters): LazyCollection;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Employee;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Employee $employee, array $data): Employee;

    public function delete(Employee $employee): void;

    /**
     * Undo a soft delete, saving the given profile changes in the same query.
     *
     * @param  array<string, mixed>  $data
     */
    public function restore(Employee $employee, array $data = []): Employee;

    public function findByEmail(string $email): ?Employee;

    /**
     * Ids of employees expected at work on the date: not terminated, already
     * joined, with an active login.
     *
     * @return list<int>
     */
    public function idsExpectedAtWork(string $date): array;

    /**
     * Ids of every employee who is not terminated.
     *
     * @return list<int>
     */
    public function activeIds(): array;
}
