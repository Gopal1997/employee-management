<?php

namespace App\Repositories\Contracts;

use App\Models\User;

interface UserRepositoryInterface
{
    /**
     * Find a user by email (case-insensitive), with their role loaded.
     */
    public function findByEmail(string $email): ?User;
}
