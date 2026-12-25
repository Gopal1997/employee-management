<?php

namespace App\Http\Requests\Attendance;

use Illuminate\Foundation\Http\FormRequest;

class AttendanceSummaryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            /**
             * Month as YYYY-MM. Default: the current month.
             *
             * @example 2026-12
             */
            'month' => ['nullable', 'date_format:Y-m'],
            /** Another employee in your scope. Default: yourself. */
            'employee_id' => ['nullable', 'integer'],
        ];
    }
}
