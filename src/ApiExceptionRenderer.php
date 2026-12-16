<?php

declare(strict_types=1);

namespace AsimCreative\ApiResponse;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Renders exceptions with the same envelope as ApiResponse, for requests that
 * expect JSON or whose path matches "api-response.exceptions.paths".
 *
 * Laravel 11+ (bootstrap/app.php):
 *
 *     ->withExceptions(function (Exceptions $exceptions) {
 *         ApiExceptionRenderer::register($exceptions);
 *     })
 */
final class ApiExceptionRenderer
{
    /**
     * Hook the renderer into Laravel's exception handler.
     */
    public static function register(Exceptions $exceptions): void
    {
        $exceptions->render(
            static fn (Throwable $e, Request $request): ?JsonResponse => self::render($e, $request)
        );
    }

    /**
     * Render the exception, or return null to let Laravel handle it.
     */
    public static function render(Throwable $e, Request $request): ?JsonResponse
    {
        if (! self::shouldRender($request)) {
            return null;
        }

        // These already carry a response of their own.
        if ($e instanceof HttpResponseException) {
            return null;
        }

        $api = self::api();
        $debug = self::debug();

        if ($e instanceof ValidationException) {
            return $api->error(
                $e->getMessage() !== '' ? $e->getMessage() : $api->message('validation'),
                $e->status,
                $e->errors(),
            );
        }

        if ($e instanceof AuthenticationException) {
            return $api->error(
                $e->getMessage() !== '' ? $e->getMessage() : $api->message('unauthorized'),
                401,
            );
        }

        if ($e instanceof AuthorizationException && ! $e->hasStatus()) {
            return $api->error(
                $e->getMessage() !== '' ? $e->getMessage() : $api->message('forbidden'),
                403,
            );
        }

        if ($e instanceof ModelNotFoundException) {
            return $api->error($debug ? $e->getMessage() : $api->message('not_found'), 404);
        }

        if ($e instanceof HttpExceptionInterface) {
            return self::renderHttpException($e, $api, $debug);
        }

        // Authorization exceptions with a custom status (e.g. denyAsNotFound()).
        if ($e instanceof AuthorizationException) {
            $status = (int) $e->status();

            return $api->error($e->getMessage() !== '' ? $e->getMessage() : self::statusText($status), $status);
        }

        return $api->build(
            success: false,
            message: $debug && $e->getMessage() !== '' ? $e->getMessage() : $api->message('server_error'),
            data: null,
            errors: null,
            meta: $debug ? ['debug' => self::debugInfo($e)] : [],
            status: 500,
        );
    }

    /**
     * Whether the request should get a JSON envelope instead of Laravel's default rendering.
     */
    public static function shouldRender(Request $request): bool
    {
        if ($request->expectsJson()) {
            return true;
        }

        /** @var array<int, string> $paths */
        $paths = (array) (self::api()->config()['exceptions']['paths'] ?? []);

        return $paths !== [] && $request->is(...$paths);
    }

    private static function renderHttpException(HttpExceptionInterface $e, ApiResponse $api, bool $debug): JsonResponse
    {
        $status = $e->getStatusCode();
        $previous = $e instanceof Throwable ? $e->getPrevious() : null;
        $message = $e instanceof Throwable ? $e->getMessage() : '';

        if ($e instanceof NotFoundHttpException && $previous instanceof ModelNotFoundException && ! $debug) {
            // Do not leak model class names and ids in production.
            $message = (string) $api->message('not_found');
        }

        if ($message === '') {
            $message = match (true) {
                $status === 401 => (string) $api->message('unauthorized'),
                $status === 403, $e instanceof AccessDeniedHttpException => (string) $api->message('forbidden'),
                $status === 404 => (string) $api->message('not_found'),
                $status === 429 => (string) $api->message('too_many_requests'),
                $status >= 500 => (string) $api->message('server_error'),
                default => self::statusText($status),
            };
        }

        /** @var array<string, string|array<int, string>> $headers */
        $headers = $e->getHeaders();

        return $api->build(
            success: false,
            message: $message,
            data: null,
            errors: null,
            meta: [],
            status: $status,
            headers: $headers,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function debugInfo(Throwable $e): array
    {
        return [
            'exception' => $e::class,
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => array_map(
                static fn (array $frame): array => Arr::except($frame, ['args']),
                $e->getTrace(),
            ),
        ];
    }

    private static function statusText(int $status): string
    {
        return Response::$statusTexts[$status] ?? 'Error';
    }

    private static function api(): ApiResponse
    {
        return Container::getInstance()->make(ApiResponse::class);
    }

    private static function debug(): bool
    {
        $container = Container::getInstance();

        return $container->bound('config') && (bool) $container->make('config')->get('app.debug', false);
    }
}
