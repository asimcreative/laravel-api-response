<?php

declare(strict_types=1);

namespace AsimCreative\ApiResponse\Tests\Feature;

use AsimCreative\ApiResponse\ApiResponse;
use AsimCreative\ApiResponse\ApiResponseServiceProvider;
use AsimCreative\ApiResponse\Tests\Fixtures\UserController;
use AsimCreative\ApiResponse\Tests\TestCase;
use Illuminate\Routing\ResponseFactory;
use Illuminate\Support\ServiceProvider;

final class ControllerTraitAndMacroTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        $router->get('api/users', [UserController::class, 'index']);
        $router->get('api/users/1', [UserController::class, 'show']);
        $router->post('api/users', [UserController::class, 'store']);
        $router->delete('api/users/1', [UserController::class, 'destroy']);
        $router->get('api/missing', [UserController::class, 'missing']);
        $router->get('api/guest', [UserController::class, 'guest']);
        $router->get('api/denied', [UserController::class, 'denied']);
        $router->post('api/invalid', [UserController::class, 'invalid']);
        $router->get('api/failed', [UserController::class, 'failed']);

        $router->get('api/macro', fn () => response()->api()->success(['via' => 'macro'], 'Hello'));
        $router->get('api/macro-error', fn () => response()->api()->error('Nope', 418));
    }

    public function test_paginated_resource_collection_from_controller(): void
    {
        $this->getJson('api/users')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.name', 'ASIM')
            ->assertJsonPath('meta.pagination.total', 5)
            ->assertJsonPath('meta.pagination.last_page', 3);
    }

    public function test_success_with_resource_from_controller(): void
    {
        $this->getJson('api/users/1')
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => 'User found.',
                'data' => ['id' => 1, 'name' => 'ASIM'],
                'errors' => null,
                'meta' => null,
            ]);
    }

    public function test_created_from_controller(): void
    {
        $this->postJson('api/users')
            ->assertCreated()
            ->assertJsonPath('message', 'User created.')
            ->assertJsonPath('data.id', 3);
    }

    public function test_no_content_from_controller(): void
    {
        $this->deleteJson('api/users/1')->assertNoContent();
    }

    public function test_error_helpers_from_controller(): void
    {
        $this->getJson('api/missing')->assertNotFound()->assertJsonPath('message', 'User not found.');
        $this->getJson('api/guest')->assertUnauthorized()->assertJsonPath('success', false);
        $this->getJson('api/denied')->assertForbidden()->assertJsonPath('success', false);
        $this->postJson('api/invalid')->assertUnprocessable()->assertJsonValidationErrors(['email'], 'errors');
        $this->getJson('api/failed')->assertStatus(503)->assertJsonPath('meta.retry_after', 30);
    }

    public function test_response_macro_returns_the_builder(): void
    {
        $this->assertTrue(ResponseFactory::hasMacro('api'));
        $this->assertInstanceOf(ApiResponse::class, response()->api());

        $this->getJson('api/macro')
            ->assertOk()
            ->assertJsonPath('data.via', 'macro')
            ->assertJsonPath('message', 'Hello');

        $this->getJson('api/macro-error')
            ->assertStatus(418)
            ->assertJsonPath('success', false);
    }

    public function test_config_is_merged_and_publishable(): void
    {
        $this->assertSame('success', config('api-response.keys.success'));

        $paths = ServiceProvider::pathsToPublish(ApiResponseServiceProvider::class, 'api-response-config');

        $this->assertCount(1, $paths);
        $this->assertSame(
            realpath(__DIR__ . '/../../config/api-response.php'),
            realpath((string) array_key_first($paths)),
        );
    }
}
