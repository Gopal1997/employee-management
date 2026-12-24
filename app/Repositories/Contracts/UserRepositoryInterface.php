<?php

namespace App\Repositories\Contracts;

use App\Models\User;

interface UserRepositoryInterface
{
    /**
     * Find a user by email (case-insensitive), with their role loaded.
     */
    public function findByEmail(string $email): ?User;

    /**
     * @param  array{name: string, email: string, password: string, role_id: int, is_active?: bool}  $data
     */
    public function create(array $data): User;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, array $data): User;

    /**
     * Revoke every API token of the user (log out on all devices).
     */
    public function revokeTokens(User $user): void;
}
