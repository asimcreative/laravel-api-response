<?php

declare(strict_types=1);

namespace AsimCreative\ApiResponse\Concerns;

use AsimCreative\ApiResponse\ApiResponse;
use Illuminate\Container\Container;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\MessageProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\ResourceCollection;

/**
 * Drop into a controller (or a base API controller) to get the envelope
 * helpers as protected methods: $this->success($user), $this->notFound(), ...
 */
trait ApiResponds
{
    protected function apiResponse(): ApiResponse
    {
        return Container::getInstance()->make(ApiResponse::class);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    protected function success(mixed $data = null, ?string $message = null, int $status = 200, array $meta = []): JsonResponse
    {
        return $this->apiResponse()->success($data, $message, $status, $meta);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    protected function created(mixed $data = null, ?string $message = null, array $meta = []): JsonResponse
    {
        return $this->apiResponse()->created($data, $message, $meta);
    }

    protected function noContent(): JsonResponse
    {
        return $this->apiResponse()->noContent();
    }

    /**
     * @param  array<string, mixed>|Arrayable<array-key, mixed>|MessageProvider|null  $errors
     * @param  array<string, mixed>  $meta
     */
    protected function error(
        ?string $message = null,
        int $status = 400,
        array|Arrayable|MessageProvider|null $errors = null,
        array $meta = [],
    ): JsonResponse {
        return $this->apiResponse()->error($message, $status, $errors, $meta);
    }

    /**
     * @param  array<string, mixed>|Arrayable<array-key, mixed>|MessageProvider  $errors
     */
    protected function validationError(array|Arrayable|MessageProvider $errors, ?string $message = null): JsonResponse
    {
        return $this->apiResponse()->validationError($errors, $message);
    }

    protected function notFound(?string $message = null): JsonResponse
    {
        return $this->apiResponse()->notFound($message);
    }

    protected function unauthorized(?string $message = null): JsonResponse
    {
        return $this->apiResponse()->unauthorized($message);
    }

    protected function forbidden(?string $message = null): JsonResponse
    {
        return $this->apiResponse()->forbidden($message);
    }

    /**
     * @param  Paginator<array-key, mixed>|CursorPaginator<array-key, mixed>|ResourceCollection  $paginator
     * @param  array<string, mixed>  $meta
     */
    protected function paginated(
        Paginator|CursorPaginator|ResourceCollection $paginator,
        ?string $message = null,
        array $meta = [],
        int $status = 200,
    ): JsonResponse {
        return $this->apiResponse()->paginated($paginator, $message, $meta, $status);
    }
}
