<?php

namespace App\Http\Requests\DataTransfer;

use App\Enums\EmployeeStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExportEmployeesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Role is checked by the role:admin route middleware.
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            /** Export only this department. */
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->whereNull('deleted_at')],
            /** Export only employees with this status. */
            'status' => ['nullable', Rule::enum(EmployeeStatus::class)],
        ];
    }
}
