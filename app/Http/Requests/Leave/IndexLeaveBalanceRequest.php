<?php

namespace App\Http\Requests\Leave;

use Illuminate\Foundation\Http\FormRequest;

class IndexLeaveBalanceRequest extends FormRequest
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
             * Default: the current year.
             *
             * @example 2026
             */
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            /** Another employee in your scope (Admin/HR: anyone; Manager: their team). Default: yourself. */
            'employee_id' => ['nullable', 'integer'],
        ];
    }
}
