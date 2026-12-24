<?php

namespace App\Http\Resources;

use App\Enums\RoleType;
use App\Models\Employee;
use Illuminate\Http\Request;

/**
 * @mixin Employee
 */
class EmployeeResource extends BaseResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee_code' => $this->employee_code,
            'name' => $this->user->name,
            'email' => $this->user->email,
            'role' => $this->user->role?->slug->value,
            'is_active' => $this->user->is_active,
            'department' => $this->department ? [
                'id' => $this->department->id,
                'name' => $this->department->name,
                'code' => $this->department->code,
            ] : null,
            'manager' => $this->manager ? [
                'id' => $this->manager->id,
                'employee_code' => $this->manager->employee_code,
                'name' => $this->manager->user->name,
            ] : null,
            'designation' => $this->designation,
            'phone' => $this->phone,
            'date_of_joining' => $this->date_of_joining->format('Y-m-d'),
            /** Shown only to Admin, HR and the employee themself. */
            'salary' => $this->when($this->canSeeSalary($request), fn () => (float) $this->salary),
            'status' => $this->status->value,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    private function canSeeSalary(Request $request): bool
    {
        $viewer = $request->user();

        return $viewer !== null
            && ($viewer->hasRole(RoleType::Admin, RoleType::Hr) || $viewer->id === $this->user_id);
    }
}
