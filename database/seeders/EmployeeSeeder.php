<?php

namespace Database\Seeders;

use App\Enums\EmployeeStatus;
use App\Enums\RoleType;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Support\EmployeeCodeGenerator;
use Illuminate\Database\Seeder;

class EmployeeSeeder extends Seeder
{
    /**
     * Gives each demo login an employee profile (employee@ reports to manager@)
     * and adds a team of fake employees. Never runs in production.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $departments = Department::pluck('id', 'code');

        $profiles = [
            'admin@example.com' => ['designation' => 'System Administrator', 'department' => 'OPS', 'salary' => 150000],
            'hr@example.com' => ['designation' => 'HR Executive', 'department' => 'HR', 'salary' => 80000],
            'manager@example.com' => ['designation' => 'Engineering Manager', 'department' => 'ENG', 'salary' => 120000],
            'employee@example.com' => ['designation' => 'Software Engineer', 'department' => 'ENG', 'salary' => 60000],
        ];

        $employees = [];

        foreach ($profiles as $email => $profile) {
            $user = User::where('email', $email)->first();

            if (! $user) {
                continue;
            }

            $employee = Employee::updateOrCreate(['user_id' => $user->id], [
                'department_id' => $departments[$profile['department']] ?? null,
                'designation' => $profile['designation'],
                'date_of_joining' => '2024-01-15',
                'salary' => $profile['salary'],
                'status' => EmployeeStatus::Active,
            ]);
            $employee->update(['employee_code' => EmployeeCodeGenerator::fromId($employee->id)]);

            $employees[$email] = $employee;
        }

        $manager = $employees['manager@example.com'] ?? null;

        if ($manager) {
            ($employees['employee@example.com'] ?? null)?->update(['manager_id' => $manager->id]);
        }

        // Fake employees only once, so re-running the seeder does not keep adding more.
        if (Employee::count() > count($employees)) {
            return;
        }

        foreach (range(1, 16) as $i) {
            Employee::factory()
                ->state([
                    'department_id' => $departments->random(),
                    // The first few join the demo manager's team.
                    'manager_id' => $i <= 5 ? $manager?->id : null,
                    'status' => $i === 16 ? EmployeeStatus::OnLeave : EmployeeStatus::Active,
                ])
                ->withRole($i === 15 ? RoleType::Manager : RoleType::Employee)
                ->create();
        }
    }
}
