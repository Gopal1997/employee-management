<?php

namespace App\Repositories\Eloquent;

use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\User;
use App\Repositories\Contracts\EmployeeRepositoryInterface;
use App\Support\EmployeeCodeGenerator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\LazyCollection;

class EloquentEmployeeRepository implements EmployeeRepositoryInterface
{
    /**
     * Relations every employee response needs (eager loaded to avoid N+1 queries).
     */
    public const RELATIONS = ['user.role', 'department', 'manager.user'];

    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        $query = Employee::query()->with(self::RELATIONS);

        $this->applyFilters($query, $filters);

        if (! empty($filters['team_of'])) {
            $managerId = (int) $filters['team_of'];
            $query->where(fn (Builder $q) => $q->where('manager_id', $managerId)->orWhere('id', $managerId));
        }

        if ($search = $filters['search'] ?? null) {
            $query->where(function (Builder $q) use ($search) {
                $q->where('employee_code', 'like', "%{$search}%")
                    ->orWhereHas('user', fn (Builder $u) => $u
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%"));
            });
        }

        // The sort column is whitelisted by the Form Request, so it is never raw user input.
        $sort = $filters['sort'] ?? 'employee_code';
        $direction = $filters['direction'] ?? 'asc';

        if ($sort === 'name') {
            $query->orderBy(User::select('name')->whereColumn('users.id', 'employees.user_id'), $direction);
        } else {
            $query->orderBy($sort, $direction);
        }

        return $query->paginate($perPage)->withQueryString();
    }

    public function lazyForExport(array $filters): LazyCollection
    {
        $query = Employee::query()->with(self::RELATIONS)->orderBy('id');

        $this->applyFilters($query, $filters);

        return $query->lazy(500);
    }

    public function create(array $data): Employee
    {
        $employee = Employee::create($data);
        $employee->update(['employee_code' => EmployeeCodeGenerator::fromId($employee->id)]);

        return $employee;
    }

    public function update(Employee $employee, array $data): Employee
    {
        $employee->update($data);

        return $employee;
    }

    public function delete(Employee $employee): void
    {
        $employee->delete();
    }

    public function restore(Employee $employee, array $data = []): Employee
    {
        $employee->fill($data)->restore();

        return $employee;
    }

    public function findByEmail(string $email): ?Employee
    {
        return Employee::query()
            ->whereHas('user', fn (Builder $q) => $q->where('email', mb_strtolower(trim($email))))
            ->first();
    }

    public function idsExpectedAtWork(string $date): array
    {
        return Employee::query()
            ->where('status', '!=', EmployeeStatus::Terminated->value)
            ->where('date_of_joining', '<=', $date)
            ->whereHas('user', fn (Builder $q) => $q->where('is_active', true))
            ->pluck('id')
            ->all();
    }

    public function activeIds(): array
    {
        return Employee::query()
            ->where('status', '!=', EmployeeStatus::Terminated->value)
            ->pluck('id')
            ->all();
    }

    /**
     * @param  Builder<Employee>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        $query
            ->when($filters['department_id'] ?? null, fn (Builder $q, $id) => $q->where('department_id', $id))
            ->when($filters['status'] ?? null, fn (Builder $q, $status) => $q->where('status', $status))
            ->when($filters['manager_id'] ?? null, fn (Builder $q, $id) => $q->where('manager_id', $id));
    }
}
