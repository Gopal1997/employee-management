<?php

namespace App\Http\Requests\Permission;

use App\Enums\RoleType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePermissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Admin only, checked by the role:admin route middleware.
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->key)) {
            $this->merge(['key' => strtolower(trim($this->key))]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            /**
             * Unique key in lower case, words separated by dots.
             *
             * @example reports.view
             */
            'key' => ['required', 'string', 'max:100', PermissionRules::KEY_FORMAT, Rule::unique('permissions', 'key')],
            /** @example View reports */
            'name' => ['required', 'string', 'max:100'],
            /** @example Open the reports page in the web app. */
            'description' => ['nullable', 'string', 'max:255'],
            /**
             * Roles to give the new permission to straight away (Admin always has it).
             *
             * @example ["hr", "manager"]
             */
            'roles' => ['nullable', 'array'],
            'roles.*' => ['string', 'distinct', Rule::enum(RoleType::class)],
        ];
    }
}
