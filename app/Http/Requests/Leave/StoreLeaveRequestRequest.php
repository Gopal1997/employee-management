<?php

namespace App\Http\Requests\Leave;

use App\Services\AttendanceService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLeaveRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Checked by the permission:leave-requests.create route middleware.
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $today = AttendanceService::now()->format('Y-m-d');

        return [
            /** @example 1 */
            'leave_type_id' => ['required', 'integer', Rule::exists('leave_types', 'id')],
            /**
             * Today or later.
             *
             * @example 2026-12-28
             */
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today],
            /**
             * On or after start_date, in the same year (split longer leave into two requests).
             *
             * @example 2026-12-30
             */
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date', $this->sameYearAsStart()],
            /** @example Family function. */
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['start_date.after_or_equal' => 'The start date cannot be in the past.'];
    }

    private function sameYearAsStart(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $start = (string) $this->input('start_date');

            if (strlen($start) >= 4 && substr((string) $value, 0, 4) !== substr($start, 0, 4)) {
                $fail('A leave request cannot span two years; split it into two requests.');
            }
        };
    }
}
