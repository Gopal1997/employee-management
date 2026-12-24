<?php

namespace App\Services;

use App\DataTransferObjects\AuthResult;
use App\Exceptions\Auth\InactiveAccountException;
use App\Exceptions\Auth\InvalidCredentialsException;
use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

class AuthService
{
    public function __construct(
        private readonly UserRepositoryInterface $users,
    ) {}

    /**
     * Check the credentials and issue a new API token.
     *
     * @throws InvalidCredentialsException when the email is unknown or the password is wrong
     * @throws InactiveAccountException when the account has been deactivated
     */
    public function login(string $email, string $password): AuthResult
    {
        $user = $this->users->findByEmail($email);

        if (! $user || ! Hash::check($password, $user->password)) {
            throw new InvalidCredentialsException;
        }

        // Checked only after a correct password, so the account status is never revealed to strangers.
        if (! $user->is_active) {
            throw new InactiveAccountException;
        }

        $minutes = (int) config('sanctum.expiration');
        $expiresAt = $minutes > 0 ? now()->addMinutes($minutes) : null;

        $token = $user->createToken('api-token', ['*'], $expiresAt)->plainTextToken;

        return new AuthResult($user, $token, $expiresAt);
    }

    /**
     * Revoke the token used for the current request (other devices stay logged in).
     */
    public function logout(User $user): void
    {
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }
    }
}
