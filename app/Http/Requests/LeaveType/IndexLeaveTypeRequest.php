<?php

namespace App\Http\Requests\LeaveType;

use Illuminate\Foundation\Http\FormRequest;

class IndexLeaveTypeRequest extends FormRequest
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
             * Matches part of the name or code.
             *
             * @example sick
             */
            'search' => ['nullable', 'string', 'max:100'],
            /** true: only paid types; false: only unpaid ones. */
            'is_paid' => ['nullable', 'boolean'],
            /** Items per page, 1 to 100. Default: 15. */
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
