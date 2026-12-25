<?php

namespace App\Http\Requests\Permission;

use Illuminate\Foundation\Http\FormRequest;

class CheckPermissionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Any logged-in user may ask about their own permissions.
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            /**
             * Permission keys to check, e.g. the ones a web page needs. Unknown keys are answered false.
             *
             * @example ["employees.view", "employees.create"]
             */
            'permissions' => ['required', 'array', 'min:1', 'max:50'],
            'permissions.*' => ['required', 'string', 'max:100'],
        ];
    }
}
