<?php

namespace App\Http\Requests\Attendance;

use App\Enums\AttendanceStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Permission by route middleware; the record by AttendancePolicy::update.
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            /**
             * HH:MM, company timezone. Send null to clear.
             *
             * @example 09:20
             */
            'check_in' => ['sometimes', 'nullable', 'date_format:H:i'],
            /**
             * HH:MM, after check_in. Send null to clear.
             *
             * @example 18:05
             */
            'check_out' => ['sometimes', 'nullable', 'date_format:H:i'],
            /** Leave out to derive it from the times (late after 09:30, half day under 4 hours). */
            'status' => ['sometimes', 'nullable', Rule::enum(AttendanceStatus::class)],
            /**
             * Why the record was corrected; required.
             *
             * @example Forgot to check out.
             */
            'note' => ['required', 'string', 'max:255'],
        ];
    }
}
