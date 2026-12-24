<?php

namespace App\Http\Resources;

use App\Models\Permission;
use Illuminate\Http\Request;

/**
 * @mixin Permission
 */
class PermissionResource extends BaseResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'key' => $this->key,
            'name' => $this->name,
            'description' => $this->description,
            /** System permissions are checked by the API: their key is fixed and they cannot be deleted. */
            'is_system' => $this->is_system,
            /** Slugs of the roles that have it (Admin always has every permission and is not listed). */
            'roles' => $this->whenLoaded('roles', fn () => $this->roles->map(fn ($role) => $role->slug->value)->sort()->values()->all()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
