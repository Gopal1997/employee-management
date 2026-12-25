<?php

namespace App\Http\Requests\Holiday;

use Illuminate\Foundation\Http\FormRequest;

class IndexHolidayRequest extends FormRequest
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
             * Year to list. Default: the current year.
             *
             * @example 2026
             */
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            /** Only this month, 1 to 12. */
            'month' => ['nullable', 'integer', 'min:1', 'max:12'],
            /**
             * Matches part of the name.
             *
             * @example Christmas
             */
            'search' => ['nullable', 'string', 'max:100'],
            /** Items per page, 1 to 100. Default: 50. */
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
