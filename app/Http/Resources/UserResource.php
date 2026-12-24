<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * @mixin User
 */
class UserResource extends BaseResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->whenLoaded('role', fn () => [
                'slug' => $this->role->slug->value,
                'name' => $this->role->name,
            ]),
            'is_active' => $this->is_active,
            /**
             * Permission keys of the user (only in GET /auth/me).
             *
             * @var list<string>
             */
            'permissions' => $this->when($request->routeIs('v1.auth.me'), fn () => $this->permissionKeys()),
            /** The employee profile of this login; null when it has none. */
            'employee' => $this->whenLoaded('employee', fn () => $this->employee ? [
                'id' => $this->employee->id,
                'employee_code' => $this->employee->employee_code,
                'designation' => $this->employee->designation,
                'department' => $this->employee->department?->only(['id', 'name', 'code']),
                'manager' => $this->employee->manager ? [
                    'id' => $this->employee->manager->id,
                    'employee_code' => $this->employee->manager->employee_code,
                    'name' => $this->employee->manager->user->name,
                ] : null,
                'date_of_joining' => $this->employee->date_of_joining->format('Y-m-d'),
                'status' => $this->employee->status->value,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
