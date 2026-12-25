<?php

namespace App\Http\Requests\Permission;

use Illuminate\Foundation\Http\FormRequest;

class IndexPermissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Admin only, checked by the role:admin route middleware.
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            /**
             * Matches part of the key or name.
             *
             * @example employees
             */
            'search' => ['nullable', 'string', 'max:100'],
            /** true: only system permissions (checked by the API); false: only custom ones. */
            'is_system' => ['nullable', 'boolean'],
            /** Items per page, 1 to 100. Default: 50. */
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
