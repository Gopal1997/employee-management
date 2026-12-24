<?php

namespace App\Support;

use App\Enums\EmployeeStatus;
use App\Enums\RoleType;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Validation rules for employee data, shared by the API Form Requests and the
 * CSV import, so a CSV row and an API request are validated exactly the same way.
 */
class EmployeeRules
{
    /**
     * Rules for creating an employee.
     *
     * @return array<string, list<mixed>>
     */
    public static function create(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['nullable', 'string', Password::min(8)],
            'role' => ['nullable', Rule::enum(RoleType::class)],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->whereNull('deleted_at')],
            'manager_id' => ['nullable', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'designation' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'regex:/^\+?[0-9\s\-()]{7,20}$/'],
            'date_of_joining' => ['required', 'date_format:Y-m-d'],
            'salary' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'status' => ['nullable', Rule::enum(EmployeeStatus::class)],
        ];
    }

    /**
     * Rules for a partial update of an employee whose login is $userId.
     *
     * @return array<string, list<mixed>>
     */
    public static function update(?int $userId): array
    {
        $rules = self::create();

        $rules['email'] = ['string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userId)];
        $rules['is_active'] = ['boolean'];
        unset($rules['password']);

        foreach ($rules as $field => $fieldRules) {
            $rules[$field] = ['sometimes', ...array_values(array_filter($fieldRules, fn ($rule) => $rule !== 'required'))];
        }

        return $rules;
    }
}
