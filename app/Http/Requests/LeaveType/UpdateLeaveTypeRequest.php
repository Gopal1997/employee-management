<?php

namespace App\Http\Requests\LeaveType;

use App\Models\LeaveType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLeaveTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Checked by the permission:leave-types.update route middleware.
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
        /** @var LeaveType|null $leaveType null only while the API docs are generated */
        $leaveType = $this->route('leaveType');

        return [
            'name' => ['sometimes', 'string', 'max:50', Rule::unique('leave_types', 'name')->ignore($leaveType?->id)],
            'code' => ['sometimes', 'string', 'max:10', 'alpha_dash:ascii', Rule::unique('leave_types', 'code')->ignore($leaveType?->id)],
            'days_per_year' => ['sometimes', 'integer', 'min:0', 'max:365'],
            'is_paid' => ['sometimes', 'boolean'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
