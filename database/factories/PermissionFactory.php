<?php

namespace Database\Factories;

use App\Models\Permission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A custom (non-system) permission, like one an Admin creates for the web app.
 *
 * @extends Factory<Permission>
 */
class PermissionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $area = fake()->unique()->lexify('area????');

        return [
            'key' => "{$area}.view",
            'name' => 'View '.$area,
            'description' => fake()->sentence(),
        ];
    }
}
