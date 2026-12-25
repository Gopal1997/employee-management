<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ChangePasswordTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/auth/password';

    /**
     * @return array{User, string}
     */
    private function loggedIn(): array
    {
        $user = User::factory()->create(['email' => 'emp@example.com']);
        $token = $this->postJson('/api/v1/auth/login', ['email' => 'emp@example.com', 'password' => 'password'])
            ->json('data.token');

        return [$user, $token];
    }

    public function test_a_user_changes_their_password_and_other_devices_are_logged_out(): void
    {
        [$user, $token] = $this->loggedIn();
        $otherDevice = $user->createToken('other')->plainTextToken;

        $this->withToken($token)->putJson(self::URL, [
            'current_password' => 'password',
            'password' => 'N3w-Secret!',
            'password_confirmation' => 'N3w-Secret!',
        ])->assertOk()->assertJsonPath('message', 'Password changed successfully.');

        $this->assertTrue(Hash::check('N3w-Secret!', $user->fresh()->password));
        $this->assertDatabaseCount('personal_access_tokens', 1);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($otherDevice)->getJson('/api/v1/auth/me')->assertUnauthorized();

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/login', ['email' => 'emp@example.com', 'password' => 'N3w-Secret!'])->assertOk();
    }

    public function test_the_current_password_must_be_right(): void
    {
        [$user, $token] = $this->loggedIn();

        $this->withToken($token)->putJson(self::URL, [
            'current_password' => 'wrong',
            'password' => 'N3w-Secret!',
            'password_confirmation' => 'N3w-Secret!',
        ])->assertUnprocessable()->assertJsonValidationErrors(['current_password' => 'The current password is incorrect.']);

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_the_new_password_is_validated(): void
    {
        [, $token] = $this->loggedIn();

        $this->withToken($token)->putJson(self::URL, ['current_password' => 'password', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->withToken($token)->putJson(self::URL, ['current_password' => 'password', 'password' => 'N3w-Secret!', 'password_confirmation' => 'other-one'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->withToken($token)->putJson(self::URL, ['current_password' => 'password', 'password' => 'password', 'password_confirmation' => 'password'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_guests_cannot_change_a_password(): void
    {
        $this->putJson(self::URL, [])->assertUnauthorized();
    }
}
