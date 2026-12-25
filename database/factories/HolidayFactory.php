<?php

namespace Database\Factories;

use App\Models\Holiday;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Holiday>
 */
class HolidayFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => ucfirst(fake()->words(2, true)).' Day',
            'date' => fake()->unique()->dateTimeBetween('2026-01-01', '2027-12-31')->format('Y-m-d'),
            'description' => null,
        ];
    }

    public function on(string $date): static
    {
        return $this->state(fn (array $attributes) => ['date' => $date]);
    }
}
