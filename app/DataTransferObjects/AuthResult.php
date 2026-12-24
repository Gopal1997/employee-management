<?php

namespace App\DataTransferObjects;

use App\Models\User;
use Carbon\CarbonInterface;

/**
 * The outcome of a successful login.
 */
final readonly class AuthResult
{
    public function __construct(
        public User $user,
        public string $token,
        public ?CarbonInterface $expiresAt,
    ) {}
}
