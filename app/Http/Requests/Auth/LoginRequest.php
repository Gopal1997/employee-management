<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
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
            /** @example admin@example.com */
            'email' => ['required', 'string', 'email', 'max:255'],
            /** @example password */
            'password' => ['required', 'string', 'max:255'],
        ];
    }
}
