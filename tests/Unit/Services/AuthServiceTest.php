<?php

namespace Tests\Unit\Services;

use App\Exceptions\Auth\InactiveAccountException;
use App\Exceptions\Auth\InvalidCredentialsException;
use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Services\AuthService;
use Illuminate\Support\Facades\Hash;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * Unit tests: the repository is mocked, so no database is used.
 */
class AuthServiceTest extends TestCase
{
    private function serviceReturning(?User $user): AuthService
    {
        /** @var UserRepositoryInterface&MockInterface $repository */
        $repository = Mockery::mock(UserRepositoryInterface::class);
        $repository->shouldReceive('findByEmail')->once()->with('emp@example.com')->andReturn($user);

        return new AuthService($repository);
    }

    private function makeUser(bool $active = true): User
    {
        return (new User)->forceFill([
            'email' => 'emp@example.com',
            'password' => Hash::make('secret-password'),
            'is_active' => $active,
        ]);
    }

    public function test_unknown_email_throws_invalid_credentials(): void
    {
        $this->expectException(InvalidCredentialsException::class);

        $this->serviceReturning(null)->login('emp@example.com', 'secret-password');
    }

    public function test_wrong_password_throws_invalid_credentials(): void
    {
        $this->expectException(InvalidCredentialsException::class);

        $this->serviceReturning($this->makeUser())->login('emp@example.com', 'wrong-password');
    }

    public function test_inactive_user_with_correct_password_throws_inactive_account(): void
    {
        $this->expectException(InactiveAccountException::class);

        $this->serviceReturning($this->makeUser(active: false))->login('emp@example.com', 'secret-password');
    }

    public function test_inactive_user_with_wrong_password_gets_invalid_credentials_not_inactive(): void
    {
        // The account status must not leak to someone who does not know the password.
        $this->expectException(InvalidCredentialsException::class);

        $this->serviceReturning($this->makeUser(active: false))->login('emp@example.com', 'wrong-password');
    }
}
