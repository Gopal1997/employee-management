<?php

namespace Database\Seeders;

use App\Enums\RoleType;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    /**
     * Create the four roles. Safe to run more than once.
     */
    public function run(): void
    {
        foreach (RoleType::cases() as $type) {
            Role::updateOrCreate(['slug' => $type], ['name' => $type->label()]);
        }
    }
}
