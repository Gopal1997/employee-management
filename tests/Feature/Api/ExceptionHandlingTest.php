<?php

namespace Tests\Feature\Api;

use App\Exceptions\BusinessException;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class ExceptionHandlingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Test-only routes that throw, to check how errors are rendered.
        Route::middleware('api')->prefix('api/v1/_test')->group(function () {
            Route::get('server-error', fn () => throw new RuntimeException('secret database detail'));
            Route::get('business-error', fn () => throw new BusinessException('Leave overlaps an existing request.', 409));
        });
    }

    public function test_unknown_api_route_returns_json_404_in_standard_format(): void
    {
        $this->getJson('/api/v1/does-not-exist')
            ->assertNotFound()
            ->assertExactJson([
                'success' => false,
                'message' => 'Resource not found.',
            ]);
    }

    public function test_wrong_http_method_returns_json_405(): void
    {
        $this->getJson('/api/v1/auth/login')
            ->assertStatus(405)
            ->assertJson([
                'success' => false,
                'message' => 'Method not allowed.',
            ]);
    }

    public function test_server_error_hides_details_when_debug_is_off(): void
    {
        config(['app.debug' => false]);

        $this->getJson('/api/v1/_test/server-error')
            ->assertStatus(500)
            ->assertExactJson([
                'success' => false,
                'message' => 'Server error. Please try again later.',
            ]);
    }

    public function test_server_error_shows_debug_details_without_stack_trace_when_debug_is_on(): void
    {
        config(['app.debug' => true]);

        $this->getJson('/api/v1/_test/server-error')
            ->assertStatus(500)
            ->assertJsonPath('success', false)
            ->assertJsonPath('debug.exception', RuntimeException::class)
            ->assertJsonPath('debug.message', 'secret database detail')
            ->assertJsonMissingPath('trace');
    }

    public function test_business_exception_uses_its_own_status_and_message(): void
    {
        $this->getJson('/api/v1/_test/business-error')
            ->assertStatus(409)
            ->assertExactJson([
                'success' => false,
                'message' => 'Leave overlaps an existing request.',
            ]);
    }
}
