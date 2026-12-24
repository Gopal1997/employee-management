<?php

namespace App\Repositories\Eloquent;

use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;

class EloquentUserRepository implements UserRepositoryInterface
{
    public function findByEmail(string $email): ?User
    {
        return User::query()
            ->with('role')
            ->where('email', mb_strtolower(trim($email)))
            ->first();
    }

    public function create(array $data): User
    {
        // role_id and is_active are set explicitly: callers pass only validated, authorised values.
        return User::create($data);
    }

    public function update(User $user, array $data): User
    {
        $user->update($data);

        return $user;
    }

    public function revokeTokens(User $user): void
    {
        $user->tokens()->delete();
    }
}
