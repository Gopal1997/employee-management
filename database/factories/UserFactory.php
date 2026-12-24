<?php

namespace Database\Factories;

use App\Enums\RoleType;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state: an active user with the Employee role.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'role_id' => fn () => Role::findOrCreateFor(RoleType::Employee)->id,
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'is_active' => true,
            'remember_token' => Str::random(10),
        ];
    }

    public function withRole(RoleType $role): static
    {
        return $this->state(fn (array $attributes) => [
            'role_id' => Role::findOrCreateFor($role)->id,
        ]);
    }

    public function admin(): static
    {
        return $this->withRole(RoleType::Admin);
    }

    public function hr(): static
    {
        return $this->withRole(RoleType::Hr);
    }

    public function manager(): static
    {
        return $this->withRole(RoleType::Manager);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
