<?php

namespace App\Http\Requests\Leave;

use App\Enums\LeaveStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexLeaveRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(LeaveStatus::class)],
            'leave_type_id' => ['nullable', 'integer'],
            /** Only this employee (within your scope). */
            'employee_id' => ['nullable', 'integer'],
            /**
             * Requests that end on or after this date.
             *
             * @example 2026-12-01
             */
            'from' => ['nullable', 'date_format:Y-m-d'],
            /**
             * Requests that start on or before this date.
             *
             * @example 2026-12-31
             */
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            /** Items per page, 1 to 100. Default: 15. */
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
