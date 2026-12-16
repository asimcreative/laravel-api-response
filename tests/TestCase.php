<?php

declare(strict_types=1);

namespace AsimCreative\ApiResponse\Tests;

use AsimCreative\ApiResponse\ApiResponse;
use AsimCreative\ApiResponse\ApiResponseServiceProvider;
use Illuminate\Testing\TestResponse;
use Orchestra\Testbench\TestCase as Orchestra;
use Symfony\Component\HttpFoundation\Response;

abstract class TestCase extends Orchestra
{
    /**
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [ApiResponseServiceProvider::class];
    }

    protected function api(): ApiResponse
    {
        return $this->app->make(ApiResponse::class);
    }

    /**
     * Wrap a JsonResponse built outside of a route so the testing assertions can be used.
     */
    protected function wrap(Response $response): TestResponse
    {
        return TestResponse::fromBaseResponse($response);
    }
}
