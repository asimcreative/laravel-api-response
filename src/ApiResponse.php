<?php

declare(strict_types=1);

namespace AsimCreative\ApiResponse;

use Illuminate\Container\Container;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\MessageProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;
use InvalidArgumentException;

/**
 * Builds JSON responses that always share the same envelope:
 *
 *     { "success": bool, "message": ?string, "data": mixed, "errors": ?object, "meta": ?object }
 */
final class ApiResponse
{
    /**
     * @var array<string, mixed>
     */
    private array $config;

    /**
     * @param  array<string, mixed>  $config  The "api-response" configuration array.
     */
    public function __construct(array $config = [])
    {
        $defaults = self::defaults();

        foreach (['keys', 'messages', 'exceptions'] as $group) {
            if (isset($config[$group]) && is_array($config[$group])) {
                $config[$group] = array_replace($defaults[$group], $config[$group]);
            }
        }

        $this->config = array_replace($defaults, $config);
    }

    /**
     * A successful response. JSON resources, resource collections and
     * paginators are unwrapped automatically.
     *
     * @param  array<string, mixed>  $meta
     */
    public function success(mixed $data = null, ?string $message = null, int $status = 200, array $meta = []): JsonResponse
    {
        [$data, $extraMeta] = $this->normalizeData($data);

        return $this->build(
            success: true,
            message: $message ?? $this->message('success'),
            data: $data,
            errors: null,
            meta: array_replace($extraMeta, $meta),
            status: $status,
        );
    }

    /**
     * A 201 Created response.
     *
     * @param  array<string, mixed>  $meta
     */
    public function created(mixed $data = null, ?string $message = null, array $meta = []): JsonResponse
    {
        return $this->success($data, $message ?? $this->message('created'), 201, $meta);
    }

    /**
     * A 204 No Content response. HTTP forbids a body on 204, so no envelope is sent.
     */
    public function noContent(): JsonResponse
    {
        $response = new JsonResponse(null, 204);
        $response->setContent('');

        return $response;
    }

    /**
     * A failed response.
     *
     * @param  array<string, mixed>|Arrayable<array-key, mixed>|MessageProvider|null  $errors
     * @param  array<string, mixed>  $meta
     */
    public function error(
        ?string $message = null,
        int $status = 400,
        array|Arrayable|MessageProvider|null $errors = null,
        array $meta = [],
    ): JsonResponse {
        return $this->build(
            success: false,
            message: $message,
            data: null,
            errors: $this->normalizeErrors($errors),
            meta: $meta,
            status: $status,
        );
    }

    /**
     * A 422 Unprocessable Content response with field errors.
     *
     * Accepts an array (["email" => ["The email field is required."]]), a
     * MessageBag, or anything that provides one, such as a Validator.
     *
     * @param  array<string, mixed>|Arrayable<array-key, mixed>|MessageProvider  $errors
     */
    public function validationError(array|Arrayable|MessageProvider $errors, ?string $message = null): JsonResponse
    {
        return $this->error($message ?? $this->message('validation'), 422, $errors);
    }

    /**
     * A 404 Not Found response.
     */
    public function notFound(?string $message = null): JsonResponse
    {
        return $this->error($message ?? $this->message('not_found'), 404);
    }

    /**
     * A 401 Unauthorized response.
     */
    public function unauthorized(?string $message = null): JsonResponse
    {
        return $this->error($message ?? $this->message('unauthorized'), 401);
    }

    /**
     * A 403 Forbidden response.
     */
    public function forbidden(?string $message = null): JsonResponse
    {
        return $this->error($message ?? $this->message('forbidden'), 403);
    }

    /**
     * A successful response for a paginated result. The items go in "data"
     * and the page information goes in "meta.pagination".
     *
     * @param  Paginator<array-key, mixed>|CursorPaginator<array-key, mixed>|ResourceCollection  $paginator
     * @param  array<string, mixed>  $meta
     */
    public function paginated(
        Paginator|CursorPaginator|ResourceCollection $paginator,
        ?string $message = null,
        array $meta = [],
        int $status = 200,
    ): JsonResponse {
        if ($paginator instanceof ResourceCollection && ! $this->isPaginator($paginator->resource)) {
            throw new InvalidArgumentException(
                'paginated() expects a resource collection created from a paginator, e.g. UserResource::collection(User::paginate()).'
            );
        }

        return $this->success($paginator, $message, $status, $meta);
    }

    /**
     * Build the envelope and wrap it in a JsonResponse.
     *
     * @param  array<string, mixed>  $meta
     * @param  array<string, string|array<int, string>>  $headers
     */
    public function build(
        bool $success,
        ?string $message,
        mixed $data,
        mixed $errors,
        array $meta,
        int $status,
        array $headers = [],
    ): JsonResponse {
        return new JsonResponse(
            $this->envelope($success, $message, $data, $errors, $meta),
            $status,
            $headers,
            (int) $this->config['json_options'],
        );
    }

    /**
     * Build the envelope array without wrapping it in a response.
     *
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    public function envelope(bool $success, ?string $message, mixed $data, mixed $errors, array $meta = []): array
    {
        $values = [
            'success' => $success,
            'message' => $message,
            'data' => $data,
            'errors' => $errors === [] ? null : $errors,
            'meta' => $meta === [] ? null : $meta,
        ];

        $payload = [];

        foreach ($values as $name => $value) {
            $key = $this->config['keys'][$name] ?? null;

            if ($key === null || $key === false || $key === '') {
                continue;
            }

            if ($value === null && $this->config['omit_null']) {
                continue;
            }

            $payload[(string) $key] = $value;
        }

        return $payload;
    }

    /**
     * The configured default message for the given type.
     */
    public function message(string $type): ?string
    {
        $message = $this->config['messages'][$type] ?? null;

        return $message === null ? null : (string) $message;
    }

    /**
     * @return array<string, mixed>
     */
    public function config(): array
    {
        return $this->config;
    }

    /**
     * Unwrap resources and paginators into [data, meta].
     *
     * @return array{0: mixed, 1: array<string, mixed>}
     */
    private function normalizeData(mixed $data): array
    {
        if ($data instanceof ResourceCollection && $this->isPaginator($data->resource)) {
            return [$data->resolve(), $this->resourceMeta($data) + $this->paginationMeta($data->resource)];
        }

        if ($data instanceof JsonResource) {
            return [$data->resolve(), $this->resourceMeta($data)];
        }

        if ($this->isPaginator($data)) {
            /** @var Paginator<array-key, mixed>|CursorPaginator<array-key, mixed> $data */
            return [$data->items(), $this->paginationMeta($data)];
        }

        return [$data, []];
    }

    /**
     * Anything added to a resource with additional() or with() becomes meta.
     *
     * @return array<string, mixed>
     */
    private function resourceMeta(JsonResource $resource): array
    {
        $container = Container::getInstance();
        $with = $container->bound('request') ? $resource->with($container->make('request')) : [];

        return array_replace($with, $resource->additional);
    }

    /**
     * @param  Paginator<array-key, mixed>|CursorPaginator<array-key, mixed>  $paginator
     * @return array<string, array<string, mixed>>
     */
    private function paginationMeta(Paginator|CursorPaginator $paginator): array
    {
        $key = (string) $this->config['pagination_key'];

        if ($paginator instanceof CursorPaginator) {
            return [$key => [
                'per_page' => $paginator->perPage(),
                'count' => count($paginator->items()),
                'next_cursor' => $paginator->nextCursor()?->encode(),
                'prev_cursor' => $paginator->previousCursor()?->encode(),
                'has_more_pages' => $paginator->hasMorePages(),
                'links' => [
                    'next' => $paginator->nextPageUrl(),
                    'prev' => $paginator->previousPageUrl(),
                ],
            ]];
        }

        $info = [
            'current_page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'count' => count($paginator->items()),
            'from' => $paginator->firstItem(),
            'to' => $paginator->lastItem(),
        ];

        $links = [];

        if ($paginator instanceof LengthAwarePaginator) {
            $info['total'] = $paginator->total();
            $info['last_page'] = $paginator->lastPage();
            $links['first'] = $paginator->url(1);
            $links['last'] = $paginator->url($paginator->lastPage());
        }

        $info['has_more_pages'] = $paginator->hasMorePages();
        $info['links'] = $links + [
            'prev' => $paginator->previousPageUrl(),
            'next' => $paginator->nextPageUrl(),
        ];

        return [$key => $info];
    }

    private function isPaginator(mixed $value): bool
    {
        return $value instanceof Paginator || $value instanceof CursorPaginator;
    }

    /**
     * @param  array<string, mixed>|Arrayable<array-key, mixed>|MessageProvider|null  $errors
     * @return array<array-key, mixed>|null
     */
    private function normalizeErrors(array|Arrayable|MessageProvider|null $errors): ?array
    {
        if ($errors instanceof MessageProvider) {
            $errors = $errors->getMessageBag();
        }

        if ($errors instanceof Arrayable) {
            $errors = $errors->toArray();
        }

        return $errors === null || $errors === [] ? null : $errors;
    }

    /**
     * @return array<string, mixed>
     */
    private static function defaults(): array
    {
        return [
            'keys' => [
                'success' => 'success',
                'message' => 'message',
                'data' => 'data',
                'errors' => 'errors',
                'meta' => 'meta',
            ],
            'omit_null' => false,
            'messages' => [
                'success' => null,
                'created' => 'Resource created successfully.',
                'validation' => 'The given data was invalid.',
                'not_found' => 'Resource not found.',
                'unauthorized' => 'Unauthenticated.',
                'forbidden' => 'This action is unauthorized.',
                'too_many_requests' => 'Too Many Attempts.',
                'server_error' => 'Server Error.',
            ],
            'pagination_key' => 'pagination',
            'json_options' => 0,
            'macro' => true,
            'exceptions' => [
                'paths' => ['api/*'],
            ],
        ];
    }
}
