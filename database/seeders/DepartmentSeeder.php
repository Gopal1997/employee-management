<?php

namespace Database\Seeders;

use App\Models\Department;
use Illuminate\Database\Seeder;

class DepartmentSeeder extends Seeder
{
    /**
     * Create the standard departments. Safe to run more than once.
     */
    public function run(): void
    {
        $departments = [
            ['code' => 'ENG', 'name' => 'Engineering', 'description' => 'Builds and maintains the company software.'],
            ['code' => 'HR', 'name' => 'Human Resources', 'description' => 'Hiring, onboarding, leave and employee relations.'],
            ['code' => 'FIN', 'name' => 'Finance', 'description' => 'Accounting, payroll and budgeting.'],
            ['code' => 'SAL', 'name' => 'Sales', 'description' => 'Finds and closes new business.'],
            ['code' => 'MKT', 'name' => 'Marketing', 'description' => 'Brand, campaigns and market research.'],
            ['code' => 'OPS', 'name' => 'Operations', 'description' => 'Facilities, IT support and daily operations.'],
        ];

        foreach ($departments as $department) {
            Department::updateOrCreate(['code' => $department['code']], $department);
        }
    }
}
