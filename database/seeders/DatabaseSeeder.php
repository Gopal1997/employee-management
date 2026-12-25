<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            PermissionSeeder::class,
            DemoUserSeeder::class,
            DepartmentSeeder::class,
            EmployeeSeeder::class,
            LeaveTypeSeeder::class,
            HolidaySeeder::class,
            LeaveBalanceSeeder::class,
            LeaveRequestSeeder::class,
            AttendanceSeeder::class,
        ]);
    }
}
