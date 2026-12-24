<?php

namespace App\Services;

use App\Enums\EmployeeStatus;
use App\Enums\RoleType;
use App\Events\EmployeeCreated;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use App\Repositories\Contracts\EmployeeRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Repositories\Eloquent\EloquentEmployeeRepository;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EmployeeService
{
    public const DEFAULT_PER_PAGE = 15;

    /** Fields stored on the users table; everything else belongs to employees. */
    private const USER_FIELDS = ['name', 'email', 'is_active'];

    private const EMPLOYEE_FIELDS = [
        'department_id', 'manager_id', 'designation', 'phone', 'date_of_joining', 'salary', 'status',
    ];

    public function __construct(
        private readonly EmployeeRepositoryInterface $employees,
        private readonly UserRepositoryInterface $users,
    ) {}

    /**
     * Admin and HR see everyone; anyone else (e.g. a Manager) sees only their own
     * team and themself, whatever permissions their role is given.
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Employee>
     */
    public function list(User $actor, array $filters): LengthAwarePaginator
    {
        if ($actor->hasRole(RoleType::Admin, RoleType::Hr)) {
            unset($filters['team_of']);
        } else {
            // -1 matches nobody: a user without an employee profile has no team.
            $filters['team_of'] = $actor->employee?->id ?? -1;
        }

        return $this->employees->paginate($filters, (int) ($filters['per_page'] ?? self::DEFAULT_PER_PAGE));
    }

    /**
     * Create the login (user) and the employee profile together, in one transaction.
     * Without a password, a random temporary one is generated and sent in the welcome email.
     *
     * @param  array<string, mixed>  $data  validated data
     */
    public function create(array $data): Employee
    {
        $temporaryPassword = empty($data['password']) ? Str::password(12) : null;
        $role = RoleType::from($data['role'] ?? RoleType::Employee->value);

        $this->assertValidManager(null, $data['manager_id'] ?? null);

        $employee = DB::transaction(function () use ($data, $role, $temporaryPassword) {
            $user = $this->users->create([
                'name' => $data['name'],
                'email' => mb_strtolower(trim($data['email'])),
                'password' => $data['password'] ?? $temporaryPassword,
                'role_id' => Role::findOrCreateFor($role)->id,
                'is_active' => true,
            ]);

            return $this->employees->create([
                'user_id' => $user->id,
                'status' => EmployeeStatus::Active->value,
                ...Arr::only($data, self::EMPLOYEE_FIELDS),
            ]);
        });

        // After the transaction: listeners (welcome email) only see committed data.
        EmployeeCreated::dispatch($employee, $temporaryPassword);

        return $employee->load(EloquentEmployeeRepository::RELATIONS);
    }

    /**
     * Partial update of the login and profile. Terminating or deactivating an
     * employee also logs them out everywhere.
     *
     * @param  array<string, mixed>  $data  validated data
     */
    public function update(Employee $employee, array $data, User $actor): Employee
    {
        $this->assertNotChangingOwnAccess($employee, $data, $actor);

        if (array_key_exists('manager_id', $data)) {
            $this->assertValidManager($employee, $data['manager_id']);
        }

        DB::transaction(function () use ($employee, $data) {
            $userData = Arr::only($data, self::USER_FIELDS);

            if (isset($userData['email'])) {
                $userData['email'] = mb_strtolower(trim($userData['email']));
            }

            if (isset($data['role'])) {
                $userData['role_id'] = Role::findOrCreateFor(RoleType::from($data['role']))->id;
            }

            if (($data['status'] ?? null) === EmployeeStatus::Terminated->value) {
                $userData['is_active'] = false;
            }

            if ($userData !== []) {
                $this->users->update($employee->user, $userData);
            }

            $employeeData = Arr::only($data, self::EMPLOYEE_FIELDS);

            if ($employeeData !== []) {
                $this->employees->update($employee, $employeeData);
            }

            if (($userData['is_active'] ?? true) === false) {
                $this->users->revokeTokens($employee->user);
            }
        });

        return $employee->refresh()->load(EloquentEmployeeRepository::RELATIONS);
    }

    /**
     * Soft-delete the profile, deactivate the login, revoke its tokens and
     * remove this person as manager of their team.
     */
    public function delete(Employee $employee): void
    {
        DB::transaction(function () use ($employee) {
            $employee->subordinates()->update(['manager_id' => null]);
            $this->users->update($employee->user, ['is_active' => false]);
            $this->users->revokeTokens($employee->user);
            $this->employees->delete($employee);
        });
    }

    /**
     * The manager must exist, have the Manager role, not be the employee themself,
     * and must not create a loop in the reporting line (A → B → A).
     *
     * @throws ValidationException
     */
    private function assertValidManager(?Employee $employee, mixed $managerId): void
    {
        if ($managerId === null) {
            return;
        }

        $fail = fn (string $message) => throw ValidationException::withMessages(['manager_id' => $message]);

        if ($employee && (int) $managerId === $employee->id) {
            $fail('An employee cannot be their own manager.');
        }

        $manager = Employee::with('user.role')->find($managerId);

        if (! $manager || ! $manager->user->hasRole(RoleType::Manager)) {
            $fail('The selected manager must be an employee with the Manager role.');
        }

        // Walk up the chain from the new manager; reaching the employee means a loop.
        for ($current = $manager, $depth = 0; $current && $employee && $depth < 50; $depth++) {
            if ($current->id === $employee->id) {
                $fail('This manager would create a loop in the reporting line.');
            }
            $current = $current->manager;
        }
    }

    /**
     * Nobody can change their own role, status or active flag (no self-promotion, no lock-out).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    private function assertNotChangingOwnAccess(Employee $employee, array $data, User $actor): void
    {
        if ($employee->user_id !== $actor->id) {
            return;
        }

        $changes = array_filter([
            'role' => isset($data['role']) && $data['role'] !== $actor->role?->slug->value,
            'status' => isset($data['status']) && $data['status'] !== $employee->status->value,
            'is_active' => isset($data['is_active']) && (bool) $data['is_active'] !== $actor->is_active,
        ]);

        if ($changes !== []) {
            throw ValidationException::withMessages(array_map(
                fn () => 'You cannot change your own role, status or active flag.',
                $changes,
            ));
        }
    }
}
