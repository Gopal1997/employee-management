<?php

namespace Database\Seeders;

use App\Enums\RoleType;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoUserSeeder extends Seeder
{
    /**
     * One demo login per role, all with the password "password".
     * Never runs in production.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $users = [
            ['name' => 'Admin User', 'email' => 'admin@example.com', 'role' => RoleType::Admin],
            ['name' => 'HR User', 'email' => 'hr@example.com', 'role' => RoleType::Hr],
            ['name' => 'Manager User', 'email' => 'manager@example.com', 'role' => RoleType::Manager],
            ['name' => 'Employee User', 'email' => 'employee@example.com', 'role' => RoleType::Employee],
        ];

        foreach ($users as $user) {
            User::updateOrCreate(
                ['email' => $user['email']],
                [
                    'name' => $user['name'],
                    'password' => 'password',
                    'role_id' => Role::findOrCreateFor($user['role'])->id,
                    'is_active' => true,
                ],
            );
        }
    }
}
