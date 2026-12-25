<?php

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_responses_carry_security_headers(): void
    {
        $this->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_cors_allows_only_the_configured_origins(): void
    {
        config(['cors.allowed_origins' => ['https://hr.example.com', 'http://localhost:5173']]);

        $this->withHeaders(['Origin' => 'https://hr.example.com', 'Access-Control-Request-Method' => 'GET'])
            ->options('/api/v1/departments')
            ->assertHeader('Access-Control-Allow-Origin', 'https://hr.example.com');

        $this->withHeaders(['Origin' => 'https://evil.example', 'Access-Control-Request-Method' => 'GET'])
            ->options('/api/v1/departments')
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_private_files_are_not_served_directly(): void
    {
        $this->get('/storage/exports/anything.csv')->assertNotFound();
    }
}
