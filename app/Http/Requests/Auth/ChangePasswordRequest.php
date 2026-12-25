<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ChangePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Any logged-in user changes their own password.
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            /**
             * The password used now (for a new employee: the temporary one from the welcome email).
             *
             * @example password
             */
            'current_password' => ['required', 'string', 'current_password:sanctum'],
            /**
             * At least 8 characters, different from the current one.
             *
             * @example N3w-Secret!
             */
            'password' => ['required', 'string', Password::min(8), 'confirmed', 'different:current_password'],
            /**
             * The new password again.
             *
             * @example N3w-Secret!
             */
            'password_confirmation' => ['required', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['current_password.current_password' => 'The current password is incorrect.'];
    }
}
