<?php

namespace Database\Seeders;

use App\Enums\PermissionType;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    /**
     * Create every system permission (PermissionType) that is missing and give a
     * newly created one to its default roles. Existing permissions keep the role
     * assignments the Admin has made, so this is safe to run after every deploy.
     */
    public function run(): void
    {
        $this->call(RoleSeeder::class);

        foreach (PermissionType::cases() as $type) {
            $permission = Permission::firstOrNew(['key' => $type->value]);
            $isNew = ! $permission->exists;

            $permission->forceFill([
                'name' => $permission->name ?? $type->label(),
                'description' => $permission->description ?? $type->description(),
                'is_system' => true,
            ])->save();

            if ($isNew) {
                $roleIds = array_map(fn ($role) => Role::findOrCreateFor($role)->id, $type->defaultRoles());
                $permission->roles()->syncWithoutDetaching($roleIds);
            }
        }
    }
}
