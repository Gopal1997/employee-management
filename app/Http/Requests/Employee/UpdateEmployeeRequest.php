<?php

namespace App\Http\Requests\Employee;

use App\Enums\RoleType;
use App\Models\Employee;
use App\Support\EmployeeRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;

class UpdateEmployeeRequest extends FormRequest
{
    /**
     * The actor must be allowed to edit this record (EmployeePolicy::update)
     * and, when a role is sent, to assign that role.
     */
    public function authorize(): bool
    {
        /** @var Employee $employee */
        $employee = $this->route('employee');

        if (! $this->user()->can('update', $employee)) {
            return false;
        }

        $role = $this->has('role') ? RoleType::tryFrom((string) $this->input('role')) : null;

        return $role === null || $this->user()->can('assignRole', [Employee::class, $role]);
    }

    protected function failedAuthorization(): void
    {
        throw new AuthorizationException('You do not have permission to perform this action.');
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
        /** @var Employee|null $employee null only while the API docs are generated */
        $employee = $this->route('employee');

        return EmployeeRules::update($employee?->user_id);
    }
}
