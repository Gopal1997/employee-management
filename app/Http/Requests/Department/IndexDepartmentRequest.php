<?php

namespace App\Http\Requests\Department;

use Illuminate\Foundation\Http\FormRequest;

class IndexDepartmentRequest extends FormRequest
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
             * @example eng
             */
            'search' => ['nullable', 'string', 'max:100'],
            /** Sort column. Default: name. */
            'sort' => ['nullable', 'string', 'in:name,code,created_at'],
            /** Sort direction. Default: asc. */
            'direction' => ['nullable', 'string', 'in:asc,desc'],
            /** Items per page, 1 to 100. Default: 15. */
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
