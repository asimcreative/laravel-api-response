<?php

declare(strict_types=1);

namespace AsimCreative\ApiResponse\Tests\Feature;

use AsimCreative\ApiResponse\ApiExceptionRenderer;
use AsimCreative\ApiResponse\Tests\TestCase;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Access\Response as AuthResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

enum InvoiceStatus: string
{
    case Paid = 'paid';
}

final class ExceptionRendererTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        ApiExceptionRenderer::register(new Exceptions($this->app->make(ExceptionHandler::class)));
    }

    protected function defineRoutes($router): void
    {
        $router->post('api/validate', function (Request $request) {
            $request->validate(['email' => 'required|email', 'name' => 'required']);

            return 'unreachable';
        });

        $router->get('api/auth', fn () => throw new AuthenticationException());
        $router->get('api/forbidden', fn () => throw new AuthorizationException('You cannot edit this post.'));
        $router->get('api/forbidden-default', fn () => throw new AuthorizationException());
        $router->get('api/as-not-found', fn () => throw AuthResponse::denyAsNotFound()->authorize());
        $router->get('api/model', fn () => throw (new ModelNotFoundException())->setModel('App\\Models\\Invoice', [42]));
        $router->get('api/invoices/{status}', fn (InvoiceStatus $status) => $status->value)->middleware(SubstituteBindings::class);
        $router->get('api/throttled', fn () => throw new ThrottleRequestsException('Too Many Attempts.', null, ['Retry-After' => '60']));
        $router->get('api/http', fn () => throw new HttpException(503, 'Down for maintenance.'));
        $router->get('api/http-empty', fn () => throw new HttpException(409));
        $router->get('api/abort', fn () => abort(402, 'Subscription required.'));
        $router->get('api/abort-500', fn () => abort(500, 'Payment gateway is not configured.'));
        $router->get('api/abort-500-empty', fn () => abort(500));
        $router->get('api/boom', fn () => throw new RuntimeException('SQLSTATE secret connection details'));
        $router->get('api/http-response', fn () => throw new HttpResponseException(response('custom', 299)));

        $router->get('web/boom', fn () => throw new RuntimeException('web failure'));
    }

    public function test_validation_exception_returns_422_with_field_errors(): void
    {
        $this->postJson('api/validate', ['email' => 'not-an-email'])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('data', null)
            ->assertJsonStructure(['message', 'errors' => ['email', 'name']])
            ->assertJsonPath('meta', null);
    }

    public function test_validation_exception_with_custom_status(): void
    {
        $exception = ValidationException::withMessages(['code' => 'Invalid code.'])->status(400);

        $response = ApiExceptionRenderer::render($exception, Request::create('/api/x', 'POST'));

        $this->assertNotNull($response);
        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame(['code' => ['Invalid code.']], $response->getData(true)['errors']);
    }

    public function test_authentication_exception_returns_401(): void
    {
        $this->getJson('api/auth')
            ->assertUnauthorized()
            ->assertExactJson([
                'success' => false,
                'message' => 'Unauthenticated.',
                'data' => null,
                'errors' => null,
                'meta' => null,
            ]);
    }

    public function test_authorization_exception_returns_403(): void
    {
        $this->getJson('api/forbidden')
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'You cannot edit this post.');
    }

    public function test_configured_messages_replace_laravels_default_texts(): void
    {
        config()->set('api-response.messages.unauthorized', 'Please sign in.');
        config()->set('api-response.messages.forbidden', 'Not allowed.');
        config()->set('api-response.messages.too_many_requests', 'Slow down.');

        $this->getJson('api/auth')->assertUnauthorized()->assertJsonPath('message', 'Please sign in.');
        $this->getJson('api/forbidden-default')->assertForbidden()->assertJsonPath('message', 'Not allowed.');
        $this->getJson('api/throttled')
            ->assertTooManyRequests()
            ->assertHeader('Retry-After', '60')
            ->assertJsonPath('message', 'Slow down.');

        // A message written by the application still wins.
        $this->getJson('api/forbidden')->assertForbidden()->assertJsonPath('message', 'You cannot edit this post.');

        // null means "send a null message", as documented in the config file.
        config()->set('api-response.messages.unauthorized', null);
        $this->getJson('api/auth')->assertUnauthorized()->assertJsonPath('message', null);
    }

    public function test_authorization_denied_as_not_found_returns_404(): void
    {
        $this->getJson('api/as-not-found')
            ->assertNotFound()
            ->assertJsonPath('success', false);
    }

    public function test_model_not_found_returns_404_without_leaking_the_model(): void
    {
        config()->set('app.debug', false);

        $response = $this->getJson('api/model')
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Resource not found.');

        $this->assertStringNotContainsString('Invoice', (string) $response->getContent());
    }

    public function test_model_not_found_shows_details_in_debug_mode(): void
    {
        config()->set('app.debug', true);

        $this->getJson('api/model')
            ->assertNotFound()
            ->assertJsonPath('message', 'No query results for model [App\\Models\\Invoice] 42');
    }

    public function test_unknown_enum_route_value_returns_404_without_leaking_the_enum(): void
    {
        config()->set('app.debug', false);

        $this->getJson('api/invoices/paid')->assertOk();

        $this->getJson('api/invoices/bogus')
            ->assertNotFound()
            ->assertJsonPath('message', 'Resource not found.');

        config()->set('app.debug', true);

        $message = (string) $this->getJson('api/invoices/bogus')->assertNotFound()->json('message');
        $this->assertStringContainsString('InvoiceStatus', $message);
    }

    public function test_unknown_route_returns_404(): void
    {
        $this->getJson('api/does-not-exist')
            ->assertNotFound()
            ->assertJsonPath('success', false);
    }

    public function test_throttle_exception_returns_429_and_keeps_headers(): void
    {
        $this->getJson('api/throttled')
            ->assertTooManyRequests()
            ->assertHeader('Retry-After', '60')
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Too Many Attempts.');
    }

    public function test_http_exception_uses_its_status_and_message(): void
    {
        $this->getJson('api/http')
            ->assertStatus(503)
            ->assertJsonPath('message', 'Down for maintenance.');

        $this->getJson('api/abort')
            ->assertStatus(402)
            ->assertJsonPath('message', 'Subscription required.');
    }

    public function test_abort_500_keeps_its_message_even_when_debug_is_off(): void
    {
        config()->set('app.debug', false);

        // A message passed to abort() is written for the client, as in Laravel's own JSON rendering.
        $this->getJson('api/abort-500')
            ->assertStatus(500)
            ->assertJsonPath('message', 'Payment gateway is not configured.')
            ->assertJsonPath('meta', null);

        $this->getJson('api/abort-500-empty')
            ->assertStatus(500)
            ->assertJsonPath('message', 'Server Error.');
    }

    public function test_http_exception_without_message_uses_status_text(): void
    {
        $this->getJson('api/http-empty')
            ->assertStatus(409)
            ->assertJsonPath('message', 'Conflict');
    }

    public function test_server_error_hides_message_when_debug_is_off(): void
    {
        config()->set('app.debug', false);

        $response = $this->getJson('api/boom')
            ->assertStatus(500)
            ->assertExactJson([
                'success' => false,
                'message' => 'Server Error.',
                'data' => null,
                'errors' => null,
                'meta' => null,
            ]);

        $this->assertStringNotContainsString('SQLSTATE', (string) $response->getContent());
    }

    public function test_server_error_shows_details_when_debug_is_on(): void
    {
        config()->set('app.debug', true);

        $this->getJson('api/boom')
            ->assertStatus(500)
            ->assertJsonPath('message', 'SQLSTATE secret connection details')
            ->assertJsonPath('meta.debug.exception', RuntimeException::class)
            ->assertJsonStructure(['meta' => ['debug' => ['exception', 'file', 'line', 'trace']]]);
    }

    public function test_api_paths_are_rendered_even_without_json_accept_header(): void
    {
        config()->set('app.debug', false);

        $this->get('api/boom')
            ->assertStatus(500)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Server Error.');
    }

    public function test_non_api_html_requests_are_left_to_laravel(): void
    {
        config()->set('app.debug', false);

        $response = $this->get('web/boom')->assertStatus(500);

        $this->assertStringNotContainsString('"success"', (string) $response->getContent());
    }

    public function test_non_api_json_requests_are_rendered(): void
    {
        config()->set('app.debug', false);

        $this->getJson('web/boom')
            ->assertStatus(500)
            ->assertJsonPath('success', false);
    }

    public function test_paths_are_configurable(): void
    {
        config()->set('app.debug', false);
        config()->set('api-response.exceptions.paths', []);

        $response = $this->get('api/boom')->assertStatus(500);

        $this->assertStringNotContainsString('"success"', (string) $response->getContent());
    }

    public function test_http_response_exceptions_are_passed_through(): void
    {
        $this->getJson('api/http-response')
            ->assertStatus(299)
            ->assertSee('custom');
    }

    public function test_renderer_respects_envelope_configuration(): void
    {
        config()->set('api-response.omit_null', true);
        config()->set('api-response.keys.success', 'ok');

        $this->getJson('api/auth')
            ->assertUnauthorized()
            ->assertExactJson(['ok' => false, 'message' => 'Unauthenticated.']);
    }
}
