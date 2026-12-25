<?php

namespace App\Http\Requests\Holiday;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreHolidayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Checked by the permission:holidays.create route middleware.
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->name)) {
            $this->merge(['name' => trim($this->name)]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            /** @example Christmas */
            'name' => ['required', 'string', 'max:100'],
            /**
             * One holiday per date.
             *
             * @example 2026-12-25
             */
            'date' => ['required', 'date_format:Y-m-d', Rule::unique('holidays', 'date')],
            /** @example Office closed. */
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['date.unique' => 'There is already a holiday on this date.'];
    }
}
