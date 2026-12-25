<?php

namespace App\Http\Requests\Department;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDepartmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Role is checked by the role:admin route middleware.
    }

    /**
     * Normalise input before validation: trim the name, upper-case the code.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(array_filter([
            'name' => is_string($this->name) ? trim($this->name) : $this->name,
            'code' => is_string($this->code) ? strtoupper(trim($this->code)) : $this->code,
        ], fn ($value) => $value !== null));
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            /** @example Engineering */
            'name' => ['required', 'string', 'max:100', Rule::unique('departments', 'name')],
            /**
             * Short unique code, letters, numbers, dash or underscore. Stored in upper case.
             *
             * @example ENG
             */
            'code' => ['required', 'string', 'max:10', 'alpha_dash:ascii', Rule::unique('departments', 'code')],
            /** @example Builds and maintains the company software. */
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
