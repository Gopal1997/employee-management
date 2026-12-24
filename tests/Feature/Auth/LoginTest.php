<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/auth/login';

    public function test_user_can_log_in_and_receives_a_token(): void
    {
        $user = User::factory()->admin()->create(['email' => 'admin@example.com']);

        $this->postJson(self::URL, ['email' => 'admin@example.com', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Logged in successfully.')
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.role.slug', 'admin')
            ->assertJsonStructure(['data' => ['token', 'expires_at', 'user' => ['id', 'name', 'email', 'role', 'is_active']]])
            ->assertJsonMissingPath('data.user.password');

        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_issued_token_works_on_a_protected_route(): void
    {
        User::factory()->create(['email' => 'emp@example.com']);

        $token = $this->postJson(self::URL, ['email' => 'emp@example.com', 'password' => 'password'])
            ->json('data.token');

        $this->withToken($token)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'emp@example.com');
    }

    public function test_email_is_matched_case_insensitively(): void
    {
        User::factory()->create(['email' => 'emp@example.com']);

        $this->postJson(self::URL, ['email' => 'EMP@Example.com', 'password' => 'password'])
            ->assertOk();
    }

    public function test_wrong_password_is_rejected_with_401(): void
    {
        User::factory()->create(['email' => 'emp@example.com']);

        $this->postJson(self::URL, ['email' => 'emp@example.com', 'password' => 'wrong-password'])
            ->assertUnauthorized()
            ->assertExactJson(['success' => false, 'message' => 'Invalid email or password.']);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_unknown_email_gets_the_same_message_as_a_wrong_password(): void
    {
        $this->postJson(self::URL, ['email' => 'nobody@example.com', 'password' => 'password'])
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Invalid email or password.');
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        User::factory()->inactive()->create(['email' => 'gone@example.com']);

        $this->postJson(self::URL, ['email' => 'gone@example.com', 'password' => 'password'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Your account is inactive. Please contact HR.');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_missing_fields_return_422_with_field_errors(): void
    {
        $this->postJson(self::URL, [])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_invalid_email_format_returns_422(): void
    {
        $this->postJson(self::URL, ['email' => 'not-an-email', 'password' => 'password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_login_is_rate_limited_after_five_attempts(): void
    {
        User::factory()->create(['email' => 'emp@example.com']);

        foreach (range(1, 5) as $attempt) {
            $this->postJson(self::URL, ['email' => 'emp@example.com', 'password' => 'wrong'])
                ->assertUnauthorized();
        }

        $this->postJson(self::URL, ['email' => 'emp@example.com', 'password' => 'password'])
            ->assertStatus(429)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Too many requests. Please try again later.')
            ->assertHeader('Retry-After');
    }
}
