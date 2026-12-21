# Laravel API Response: one consistent JSON response format for Laravel APIs

Laravel API Response is a free, open-source package for Laravel 12 and 13 that gives every API response, including errors, validation failures, paginated lists and uncaught exceptions, the same JSON envelope (`success`, `message`, `data`, `errors`, `meta`). It is built by [Muhammad Asim Saleem](https://www.asimsaleem.dev).

[![CI](https://github.com/asimcreative/laravel-api-response/actions/workflows/ci.yml/badge.svg)](https://github.com/asimcreative/laravel-api-response/actions/workflows/ci.yml) [![Latest Version](https://img.shields.io/packagist/v/asimcreative/laravel-api-response.svg)](https://packagist.org/packages/asimcreative/laravel-api-response) [![Total Downloads](https://img.shields.io/packagist/dt/asimcreative/laravel-api-response.svg)](https://packagist.org/packages/asimcreative/laravel-api-response) [![Laravel](https://img.shields.io/badge/Laravel-12%20%7C%2013-FF2D20.svg?style=flat-square&logo=laravel&logoColor=white)](https://laravel.com) [![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg?style=flat-square)](LICENSE)

```bash
composer require asimcreative/laravel-api-response
```

Mobile and frontend teams should not have to guess whether an endpoint returns `{ "data": ... }`, `{ "user": ... }`, a bare array, or Laravel's default validation shape. This package makes every response, including errors, validation failures, paginated lists and uncaught exceptions, look the same:

```json
{
    "success": true,
    "message": "Order placed.",
    "data": { "id": 1042, "total": 2500 },
    "errors": null,
    "meta": null
}
```

## Features

- Controller trait with `success()`, `created()`, `noContent()`, `error()`, `validationError()`, `notFound()`, `unauthorized()`, `forbidden()` and `paginated()`.
- Works with API Resources, Resource Collections, length-aware, simple and cursor paginators.
- Pagination details go to `meta.pagination`; the list of items stays in `data`.
- Optional exception renderer for `bootstrap/app.php`, so validation errors, 401, 403, 404, 429 and 500 responses use the same envelope.
- Server error details are hidden when `app.debug` is off.
- Configurable key names, default messages, and an option to omit null keys.
- Optional `response()->api()` macro.

## Requirements

- PHP 8.2+
- Laravel 12 or 13

## Installation

```bash
composer require asimcreative/laravel-api-response
```

The service provider is registered automatically through package discovery.

To change key names or default messages, publish the config file:

```bash
php artisan vendor:publish --tag=api-response-config
```

This creates `config/api-response.php`.

## Usage

### In controllers

Add the `ApiResponds` trait to a controller, or to a base API controller that your other controllers extend:

```php
use App\Http\Resources\OrderResource;
use App\Models\Order;
use AsimCreative\ApiResponse\Concerns\ApiResponds;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    use ApiResponds;

    public function index(): JsonResponse
    {
        return $this->paginated(OrderResource::collection(Order::latest()->paginate(15)));
    }

    public function show(Order $order): JsonResponse
    {
        return $this->success(new OrderResource($order));
    }

    public function store(Request $request): JsonResponse
    {
        $order = Order::create($request->validate(['total' => 'required|integer']));

        return $this->created(new OrderResource($order), 'Order placed.');
    }

    public function destroy(Order $order): JsonResponse
    {
        $order->delete();

        return $this->noContent();
    }
}
```

The trait methods are `protected`, so they can never be called as route actions.

### Without the trait

Resolve the builder from the container, or use the response macro:

```php
use AsimCreative\ApiResponse\ApiResponse;

return app(ApiResponse::class)->success($user);

return response()->api()->success($user, 'Profile updated.');
return response()->api()->error('Coupon has expired.', 410);
```

`response()->api()` returns the `ApiResponse` builder, so every method listed below is available on it.

## Examples

### Success with meta

```php
return $this->success($stats, 'Dashboard loaded.', 200, ['cached_at' => now()->toIso8601String()]);
```

```json
{
    "success": true,
    "message": "Dashboard loaded.",
    "data": { "orders": 120, "revenue": 450000 },
    "errors": null,
    "meta": { "cached_at": "2026-12-16T10:00:00+05:00" }
}
```

### Errors

```php
return $this->error('Payment gateway is down.', 503);
return $this->notFound('Invoice not found.');
return $this->unauthorized();
return $this->forbidden('Only admins can refund orders.');
```

```json
{
    "success": false,
    "message": "Invoice not found.",
    "data": null,
    "errors": null,
    "meta": null
}
```

### Validation errors

`validationError()` accepts an array, a `MessageBag`, or a `Validator`:

```php
$validator = Validator::make($request->all(), ['email' => 'required|email']);

if ($validator->fails()) {
    return $this->validationError($validator);
}
```

```json
{
    "success": false,
    "message": "The given data was invalid.",
    "data": null,
    "errors": {
        "email": ["The email field is required."]
    },
    "meta": null
}
```

### Pagination

`paginated()` accepts a `LengthAwarePaginator`, a simple `Paginator`, a `CursorPaginator`, or a resource collection built from any of them:

```php
return $this->paginated(UserResource::collection(User::paginate(2)));
```

```json
{
    "success": true,
    "message": null,
    "data": [
        { "id": 3, "name": "Asim" },
        { "id": 4, "name": "Sara" }
    ],
    "errors": null,
    "meta": {
        "pagination": {
            "current_page": 2,
            "per_page": 2,
            "count": 2,
            "from": 3,
            "to": 4,
            "total": 5,
            "last_page": 3,
            "has_more_pages": true,
            "links": {
                "first": "https://example.com/api/users?page=1",
                "last": "https://example.com/api/users?page=3",
                "prev": "https://example.com/api/users?page=1",
                "next": "https://example.com/api/users?page=3"
            }
        }
    }
}
```

A simple `Paginator` has no `total`, `last_page`, `first` or `last` link. A `CursorPaginator` returns:

```json
"pagination": {
    "per_page": 15,
    "count": 15,
    "next_cursor": "eyJpZCI6MTUsIl9wb2ludHNUb05leHRJdGVtcyI6dHJ1ZX0",
    "prev_cursor": null,
    "has_more_pages": true,
    "links": {
        "next": "https://example.com/api/feed?cursor=eyJpZCI6MTUsIl9wb2ludHNUb05leHRJdGVtcyI6dHJ1ZX0",
        "prev": null
    }
}
```

`success()` unwraps paginators the same way, so `paginated()` mainly makes the intent explicit (and rejects a resource collection that was not built from a paginator).

### API Resources

A `JsonResource` or `ResourceCollection` is resolved into `data`, without the usual `{ "data": ... }` wrapper. Anything added with `additional()` or a resource's `with()` method is placed in `meta`:

```php
return $this->success((new UserResource($user))->additional(['token' => $token]));
```

```json
{
    "success": true,
    "message": null,
    "data": { "id": 1, "name": "Asim" },
    "errors": null,
    "meta": { "token": "..." }
}
```

## Exception rendering

Register the renderer in `bootstrap/app.php` so exceptions thrown anywhere in your API also use the envelope:

```php
use AsimCreative\ApiResponse\ApiExceptionRenderer;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware) {
        //
    })
    ->withExceptions(function (Exceptions $exceptions) {
        ApiExceptionRenderer::register($exceptions);
    })
    ->create();
```

It renders only requests that expect JSON (`$request->expectsJson()`) or whose path matches `api-response.exceptions.paths` (default `api/*`). Everything else, such as your web pages, is left to Laravel.

| Exception | Status | Message | `errors` |
| --- | --- | --- | --- |
| `ValidationException` | 422 (or the exception's status) | Laravel's validation message | field errors |
| `AuthenticationException` | 401 | the exception's message, or `messages.unauthorized` when it is Laravel's default | `null` |
| `AuthorizationException`, `AccessDeniedHttpException` | 403 | the exception's message, or `messages.forbidden` when it is Laravel's default | `null` |
| `ModelNotFoundException`, `NotFoundHttpException` | 404 | `Resource not found.` for missing models and unknown enum values in a route (real message when debug is on); the exception's message otherwise | `null` |
| `ThrottleRequestsException` | 429 | `messages.too_many_requests` when it is Laravel's default (`Too Many Attempts.`) | `null` |
| Any other `HttpException` (e.g. `abort(402, '...')`) | its status | its message, or the HTTP status text | `null` |
| Anything else | 500 | `Server Error.` | `null` |

Details:

- Response headers from HTTP exceptions are kept, so `Retry-After` and `X-RateLimit-*` still reach the client on 429.
- When `app.debug` is **false**, an unexpected exception (the "Anything else" row) never shows its message, and a missing model never reveals the model class or id. Messages of HTTP exceptions are sent as written at any status, including `abort(500, '...')`, the same as Laravel's own JSON errors, so only put text meant for the client there.
- When `app.debug` is **true**, a 500 response includes the real message and `meta.debug` with `exception`, `file`, `line` and `trace`.
- `HttpResponseException` and exceptions that define their own `render()` method keep their own response.

You can also call the renderer yourself, for example from a custom handler:

```php
$response = ApiExceptionRenderer::render($exception, $request); // JsonResponse or null
```

## Configuration

`config/api-response.php`:

```php
return [
    // Rename keys, or set one to null to drop it from every response.
    'keys' => [
        'success' => 'success',
        'message' => 'message',
        'data' => 'data',
        'errors' => 'errors',
        'meta' => 'meta',
    ],

    // Leave out top-level keys whose value is null.
    'omit_null' => false,

    // Used when no message is passed, and by the exception renderer.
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

    // Key inside "meta" that holds pagination details.
    'pagination_key' => 'pagination',

    // json_encode() flags, e.g. JSON_UNESCAPED_UNICODE for Urdu text.
    'json_options' => 0,

    // Register response()->api().
    'macro' => true,

    'exceptions' => [
        // Paths rendered as JSON even without an "Accept: application/json" header.
        'paths' => ['api/*'],
    ],
];
```

For example, to match an existing contract that uses `status` and `result`, and to drop null keys:

```php
'keys' => ['success' => 'status', 'data' => 'result'],
'omit_null' => true,
```

```json
{ "status": true, "result": { "id": 1 } }
```

## API reference

All methods return `Illuminate\Http\JsonResponse`. The same methods exist on the `ApiResponds` trait (as `protected`) and on the `ApiResponse` class (as `public`).

| Method | Status | Notes |
| --- | --- | --- |
| `success(mixed $data = null, ?string $message = null, int $status = 200, array $meta = [])` | 200 | Unwraps resources and paginators. |
| `created(mixed $data = null, ?string $message = null, array $meta = [])` | 201 | Default message from config. |
| `noContent()` | 204 | Empty body, as HTTP requires for 204. |
| `error(?string $message = null, int $status = 400, array\|Arrayable\|MessageProvider\|null $errors = null, array $meta = [])` | 400 | |
| `validationError(array\|Arrayable\|MessageProvider $errors, ?string $message = null)` | 422 | Accepts arrays, `MessageBag` and `Validator`. |
| `notFound(?string $message = null)` | 404 | |
| `unauthorized(?string $message = null)` | 401 | |
| `forbidden(?string $message = null)` | 403 | |
| `paginated(Paginator\|CursorPaginator\|ResourceCollection $paginator, ?string $message = null, array $meta = [], int $status = 200)` | 200 | Items in `data`, details in `meta.pagination`. |

Extra methods on the `ApiResponse` class:

| Method | Description |
| --- | --- |
| `build(bool $success, ?string $message, mixed $data, mixed $errors, array $meta, int $status, array $headers = [])` | Build any response with the envelope. |
| `envelope(bool $success, ?string $message, mixed $data, mixed $errors, array $meta = [])` | The envelope as an array, without a response. |
| `message(string $type)` | A default message from config, e.g. `message('not_found')`. |
| `config()` | The resolved configuration array. |

`ApiExceptionRenderer`:

| Method | Description |
| --- | --- |
| `register(Exceptions $exceptions): void` | Hook into Laravel's exception handler. |
| `render(Throwable $e, Request $request): ?JsonResponse` | Render one exception, or return `null` to let Laravel handle it. |
| `shouldRender(Request $request): bool` | Whether the request gets the JSON envelope. |

Every response goes through the same envelope, so empty `errors` and `meta` arrays are sent as `null`.

## FAQ

### Is Laravel API Response free?

Yes. It is open source under the MIT License and installs from Packagist with `composer require asimcreative/laravel-api-response`. The service provider is registered automatically through package discovery.

### Which Laravel and PHP versions are supported?

Laravel 12 and 13 on PHP 8.2 or newer. CI runs the tests on PHP 8.2, 8.3 and 8.4 with Laravel 12, on PHP 8.3 and 8.4 with Laravel 13, and once with the lowest allowed dependency versions.

### How is this different from Laravel API Resources?

API Resources shape a model into JSON; they do not decide the outer response format, errors or exception output. This package works on top of them: a resource is placed in `data`, `additional()` values go to `meta`, and errors and exceptions use the same envelope.

### Can I keep my existing key names?

Yes. Every top-level key can be renamed (for example `status` and `result`) or dropped in `config/api-response.php`, and `omit_null` leaves out keys whose value is null.

### Does it leak exception details in production?

No. When `app.debug` is off, an unexpected exception is rendered as `Server Error.` without its message, and a missing model never reveals the model class or id. Debug details are only added while `app.debug` is on. The one message that is always sent is the one you pass to `abort()` or an `HttpException` yourself, as in Laravel.

### Does it change my web pages' error responses?

No. The exception renderer only handles requests that expect JSON or whose path matches `api-response.exceptions.paths` (default `api/*`); everything else is left to Laravel.

## Testing

```bash
composer install
vendor/bin/phpunit
```

The tests use [Orchestra Testbench](https://github.com/orchestral/testbench) to boot a real Laravel application and cover every response method, pagination meta, resources, the response macro and the exception renderer, including hidden error details with debug off.

## Contributing

Contributions are welcome. Please:

1. Open an issue first for larger changes so we can agree on the approach.
2. Add or update tests for any change in behaviour.
3. Keep the code style consistent (PSR-12, `declare(strict_types=1);`, typed signatures).
4. Run `vendor/bin/phpunit` before opening a pull request.

Please report security issues privately through the contact section of [asimsaleem.dev](https://www.asimsaleem.dev) instead of opening a public issue.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

The MIT License (MIT). See [LICENSE](LICENSE) for details.

Built by [Muhammad Asim Saleem](https://www.asimsaleem.dev).
