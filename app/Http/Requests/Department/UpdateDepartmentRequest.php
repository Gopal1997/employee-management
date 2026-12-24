<?php

namespace App\Http\Requests\Department;

use App\Models\Department;
use Illuminate\Validation\Rule;

/**
 * Partial update: only the fields sent are validated and changed.
 */
class UpdateDepartmentRequest extends StoreDepartmentRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        /** @var Department $department */
        $department = $this->route('department');

        return [
            /** @example Engineering */
            'name' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('departments', 'name')->ignore($department->id)],
            /** @example ENG */
            'code' => ['sometimes', 'required', 'string', 'max:10', 'alpha_dash:ascii', Rule::unique('departments', 'code')->ignore($department->id)],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}
