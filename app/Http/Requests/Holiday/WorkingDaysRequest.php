<?php

namespace App\Http\Requests\Holiday;

use App\Services\WorkingDayCalculator;
use Illuminate\Foundation\Http\FormRequest;

class WorkingDaysRequest extends FormRequest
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
             * First day, included.
             *
             * @example 2026-12-21
             */
            'start_date' => ['required', 'date_format:Y-m-d'],
            /**
             * Last day, included; on or after start_date and at most 366 days later.
             *
             * @example 2026-12-31
             */
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date',
                'before:'.$this->maxEndDate()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['end_date.before' => 'The range can be at most '.WorkingDayCalculator::MAX_RANGE_DAYS.' days.'];
    }

    private function maxEndDate(): string
    {
        $start = strtotime((string) $this->input('start_date')) ?: time();

        return date('Y-m-d', strtotime('+'.WorkingDayCalculator::MAX_RANGE_DAYS.' days', $start));
    }
}
