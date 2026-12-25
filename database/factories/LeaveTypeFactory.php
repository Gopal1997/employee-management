<?php

namespace Database\Factories;

use App\Models\LeaveType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LeaveType>
 */
class LeaveTypeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = ucfirst(fake()->unique()->word()).' Leave';

        return [
            'name' => $name,
            'code' => strtoupper(fake()->unique()->lexify('??')).fake()->numberBetween(1, 9),
            'days_per_year' => fake()->numberBetween(5, 20),
            'is_paid' => true,
            'description' => null,
        ];
    }

    public function unpaid(): static
    {
        return $this->state(fn (array $attributes) => ['is_paid' => false, 'days_per_year' => 0]);
    }
}
