<?php

namespace App\Http\Requests\Employee;

use App\Enums\EmployeeStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Roles are checked by the route middleware; a manager is limited to their team by the service.
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            /**
             * Matches part of the employee code, name or email.
             *
             * @example EMP-0001
             */
            'search' => ['nullable', 'string', 'max:100'],
            /** Only employees of this department. */
            'department_id' => ['nullable', 'integer'],
            /** Only employees with this status. */
            'status' => ['nullable', Rule::enum(EmployeeStatus::class)],
            /** Only employees who report to this employee id. */
            'manager_id' => ['nullable', 'integer'],
            /** Sort column. Default: employee_code. */
            'sort' => ['nullable', 'string', 'in:employee_code,name,date_of_joining,created_at'],
            /** Sort direction. Default: asc. */
            'direction' => ['nullable', 'string', 'in:asc,desc'],
            /** Items per page, 1 to 100. Default: 15. */
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
