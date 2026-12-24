<?php

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApiDocumentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_docs_are_not_public_outside_the_local_environment(): void
    {
        // Tests run in the "testing" environment, where the docs are closed by default.
        $this->get('/docs/api')->assertForbidden();
        $this->get('/')->assertForbidden();
    }

    public function test_home_page_shows_the_api_documentation(): void
    {
        Gate::define('viewApiDocs', fn ($user = null) => true);

        $this->get('/')
            ->assertOk()
            ->assertSee('Employee Management API');
    }

    public function test_openapi_spec_generates_and_documents_every_api_route(): void
    {
        Gate::define('viewApiDocs', fn ($user = null) => true);

        $response = $this->getJson('/docs/api.json')->assertOk();

        $documentedPaths = array_keys($response->json('paths'));

        $apiRoutes = collect(Route::getRoutes()->getRoutes())
            ->map(fn ($route) => $route->uri())
            ->filter(fn (string $uri) => Str::startsWith($uri, 'api/'))
            ->map(fn (string $uri) => '/'.Str::after($uri, 'api/'))
            ->unique();

        foreach ($apiRoutes as $path) {
            $this->assertContains($path, $documentedPaths, "API route {$path} is missing from the OpenAPI spec.");
        }
    }

    public function test_role_protected_routes_document_their_allowed_roles_and_403(): void
    {
        Gate::define('viewApiDocs', fn ($user = null) => true);

        Route::middleware(['api', 'auth:sanctum', 'role:admin,hr'])
            ->get('api/v1/_test/hr-area', fn () => ['ok' => true]);

        $operation = $this->getJson('/docs/api.json')->json('paths./v1/_test/hr-area.get');

        $this->assertNotNull($operation, 'The test route should be in the spec.');
        $this->assertStringContainsString('**Allowed roles:** Admin, HR.', $operation['description']);
        $this->assertArrayHasKey('403', $operation['responses']);
    }

    public function test_permission_protected_routes_document_their_permission_and_default_roles(): void
    {
        Gate::define('viewApiDocs', fn ($user = null) => true);

        $operation = $this->getJson('/docs/api.json')->json('paths./v1/employees.post');

        $this->assertStringContainsString('**Required permission:** `employees.create`.', $operation['description']);
        $this->assertStringContainsString('by default also: HR.', $operation['description']);
        $this->assertArrayHasKey('403', $operation['responses']);
    }

    public function test_protected_routes_are_documented_with_bearer_auth_and_login_as_public(): void
    {
        Gate::define('viewApiDocs', fn ($user = null) => true);

        $spec = $this->getJson('/docs/api.json')->json();

        $this->assertSame('bearer', data_get($spec, 'components.securitySchemes.http.scheme'));
        $this->assertSame([], data_get($spec, 'paths./v1/auth/login.post.security'));
        $this->assertNull(data_get($spec, 'paths./v1/auth/me.get.security'), 'me should use the global bearer security');
    }
}
