<?php

namespace App\Http\Requests\Attendance;

use App\Enums\AttendanceStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexAttendanceRequest extends FormRequest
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
            /** Only this employee (within your scope). */
            'employee_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::enum(AttendanceStatus::class)],
            /**
             * From this date, included.
             *
             * @example 2026-12-01
             */
            'from' => ['nullable', 'date_format:Y-m-d'],
            /**
             * Up to this date, included.
             *
             * @example 2026-12-31
             */
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            /** Items per page, 1 to 100. Default: 31. */
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
