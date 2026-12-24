<?php

namespace App\Http\Requests\Employee;

use App\Enums\RoleType;
use App\Models\Employee;
use App\Support\EmployeeRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;

class StoreEmployeeRequest extends FormRequest
{
    /**
     * The route needs the employees.create permission; only an Admin may create
     * Admins or HR users, everyone else only Employees and Managers.
     */
    public function authorize(): bool
    {
        $role = RoleType::tryFrom((string) $this->input('role', RoleType::Employee->value));

        return $role === null // an unknown role is reported by validation (422)
            || $this->user()->can('assignRole', [Employee::class, $role]);
    }

    protected function failedAuthorization(): void
    {
        throw new AuthorizationException('You are not allowed to assign this role.');
    }

    protected function prepareForValidation(): void
    {
        $this->merge(array_filter([
            'name' => is_string($this->name) ? trim($this->name) : $this->name,
            'email' => is_string($this->email) ? mb_strtolower(trim($this->email)) : $this->email,
        ], fn ($value) => $value !== null));
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return EmployeeRules::create();
    }
}
