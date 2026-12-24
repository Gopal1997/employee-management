<?php

namespace Database\Factories;

use App\Enums\EmployeeStatus;
use App\Enums\RoleType;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Support\EmployeeCodeGenerator;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'department_id' => Department::factory(),
            'manager_id' => null,
            'designation' => fake()->jobTitle(),
            'phone' => fake()->numerify('+91 98#######'),
            'date_of_joining' => fake()->dateTimeBetween('-5 years', 'now')->format('Y-m-d'),
            'salary' => fake()->numberBetween(25, 200) * 1000,
            'status' => EmployeeStatus::Active,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Employee $employee) {
            if ($employee->employee_code === null) {
                $employee->update(['employee_code' => EmployeeCodeGenerator::fromId($employee->id)]);
            }
        });
    }

    /**
     * Give the employee's login a specific role.
     */
    public function withRole(RoleType $role): static
    {
        return $this->state(fn (array $attributes) => [
            'user_id' => User::factory()->withRole($role),
        ]);
    }

    public function managedBy(Employee $manager): static
    {
        return $this->state(fn (array $attributes) => ['manager_id' => $manager->id]);
    }

    public function inDepartment(Department $department): static
    {
        return $this->state(fn (array $attributes) => ['department_id' => $department->id]);
    }
}
