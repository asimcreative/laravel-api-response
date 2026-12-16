<?php

declare(strict_types=1);

namespace AsimCreative\ApiResponse;

use Illuminate\Container\Container;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Routing\ResponseFactory;
use Illuminate\Support\ServiceProvider;

final class ApiResponseServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/api-response.php', 'api-response');

        // Not a singleton: the config is read on every resolve so runtime
        // changes (and tests that change config) are always respected.
        $this->app->bind(ApiResponse::class, static function (Application $app): ApiResponse {
            /** @var array<string, mixed> $config */
            $config = (array) $app->make('config')->get('api-response', []);

            return new ApiResponse($config);
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/api-response.php' => $this->app->configPath('api-response.php'),
            ], 'api-response-config');
        }

        if ($this->app->make('config')->get('api-response.macro', true) && ! ResponseFactory::hasMacro('api')) {
            ResponseFactory::macro('api', static fn (): ApiResponse => Container::getInstance()->make(ApiResponse::class));
        }
    }
}
