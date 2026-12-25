<?php

namespace App\Http\Requests\Permission;

use App\Models\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePermissionRequest extends FormRequest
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
        /** @var Permission|null $permission null only while the API docs are generated */
        $permission = $this->route('permission');

        return [
            /**
             * Only custom permissions can change their key.
             *
             * @example reports.view
             */
            'key' => ['sometimes', 'string', 'max:100', PermissionRules::KEY_FORMAT,
                Rule::unique('permissions', 'key')->ignore($permission?->id)],
            'name' => ['sometimes', 'string', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
