<?php

namespace App\Support;

use App\Enums\EmployeeStatus;
use App\Enums\RoleType;
use App\Models\Employee;
use App\Models\User;
use Closure;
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
            'email' => ['required', 'string', 'email', 'max:255', self::uniqueEmail()],
            'password' => ['nullable', 'string', Password::min(8)],
            'role' => ['nullable', Rule::enum(RoleType::class)],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->whereNull('deleted_at')],
            'manager_id' => ['nullable', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'designation' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'regex:/^\+?[0-9\s\-()]{7,20}$/'],
            'date_of_joining' => ['required', 'date_format:Y-m-d'],
            'salary' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'status' => ['filled', Rule::enum(EmployeeStatus::class)], // optional, but never null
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

        $rules['email'] = ['string', 'email', 'max:255', self::uniqueEmail($userId)];
        $rules['is_active'] = ['boolean'];
        unset($rules['password']);

        foreach ($rules as $field => $fieldRules) {
            $rules[$field] = ['sometimes', ...array_values(array_filter($fieldRules, fn ($rule) => $rule !== 'required'))];
        }

        return $rules;
    }

    /**
     * The email must not belong to any other login. When it belongs to a deleted
     * employee (their login is kept, only deactivated), the message says how to
     * restore them instead.
     */
    private static function uniqueEmail(?int $ignoreUserId = null): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($ignoreUserId): void {
            if (! is_string($value)) {
                return; // reported by the string rule
            }

            $user = User::query()
                ->where('email', mb_strtolower(trim($value)))
                ->when($ignoreUserId !== null, fn ($query) => $query->whereKeyNot($ignoreUserId))
                ->first(['id']);

            if ($user === null) {
                return;
            }

            $deleted = Employee::onlyTrashed()->where('user_id', $user->id)->first(['id']);

            $fail($deleted === null
                ? 'The :attribute has already been taken.'
                : "The :attribute belongs to a deleted employee. Restore them with POST /api/v1/employees/{$deleted->id}/restore.");
        };
    }
}
