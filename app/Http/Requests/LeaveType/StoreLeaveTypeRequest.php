<?php

namespace App\Http\Requests\LeaveType;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLeaveTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Checked by the permission:leave-types.create route middleware.
    }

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
            /** @example Casual Leave */
            'name' => ['required', 'string', 'max:50', Rule::unique('leave_types', 'name')],
            /**
             * Short unique code, stored in upper case.
             *
             * @example CL
             */
            'code' => ['required', 'string', 'max:10', 'alpha_dash:ascii', Rule::unique('leave_types', 'code')],
            /**
             * Days each employee gets per year, 0 to 365. Always 0 for unpaid leave.
             *
             * @example 12
             */
            'days_per_year' => ['required', 'integer', 'min:0', 'max:365'],
            /** Paid leave uses the yearly balance; unpaid leave needs none. Default: true. */
            'is_paid' => ['sometimes', 'boolean'],
            /** @example For personal matters. */
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }
}
