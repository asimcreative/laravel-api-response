<?php

declare(strict_types=1);

namespace AsimCreative\ApiResponse\Tests\Feature;

use AsimCreative\ApiResponse\ApiResponse;
use AsimCreative\ApiResponse\Tests\TestCase;
use Illuminate\Support\Collection;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Facades\Validator;

final class ApiResponseTest extends TestCase
{
    public function test_success_returns_the_full_envelope(): void
    {
        $response = $this->wrap($this->api()->success(['id' => 1], 'Fetched.'));

        $response->assertOk();
        $this->assertSame([
            'success' => true,
            'message' => 'Fetched.',
            'data' => ['id' => 1],
            'errors' => null,
            'meta' => null,
        ], $response->json());
    }

    public function test_success_defaults_to_null_message_and_data(): void
    {
        $this->wrap($this->api()->success())
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => null,
                'data' => null,
                'errors' => null,
                'meta' => null,
            ]);
    }

    public function test_success_accepts_custom_status_and_meta(): void
    {
        $this->wrap($this->api()->success(['queued' => true], 'Accepted.', 202, ['request_id' => 'abc']))
            ->assertStatus(202)
            ->assertJsonPath('meta.request_id', 'abc')
            ->assertJsonPath('data.queued', true);
    }

    public function test_success_serializes_collections_and_arrayables(): void
    {
        $this->wrap($this->api()->success(new Collection([1, 2, 3])))
            ->assertJsonPath('data', [1, 2, 3]);
    }

    public function test_created_returns_201_with_default_message(): void
    {
        $this->wrap($this->api()->created(['id' => 9]))
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Resource created successfully.')
            ->assertJsonPath('data.id', 9);
    }

    public function test_created_accepts_a_custom_message(): void
    {
        $this->wrap($this->api()->created(['id' => 9], 'Order placed.'))
            ->assertJsonPath('message', 'Order placed.');
    }

    public function test_no_content_returns_204_with_empty_body(): void
    {
        $response = $this->api()->noContent();

        $this->assertSame(204, $response->getStatusCode());
        $this->assertSame('', $response->getContent());
    }

    public function test_error_defaults_to_400(): void
    {
        $this->wrap($this->api()->error('Coupon has expired.'))
            ->assertStatus(400)
            ->assertExactJson([
                'success' => false,
                'message' => 'Coupon has expired.',
                'data' => null,
                'errors' => null,
                'meta' => null,
            ]);
    }

    public function test_error_with_status_errors_and_meta(): void
    {
        $this->wrap($this->api()->error('Conflict.', 409, ['sku' => ['Already taken.']], ['hint' => 'Use another SKU']))
            ->assertStatus(409)
            ->assertJsonPath('errors.sku.0', 'Already taken.')
            ->assertJsonPath('meta.hint', 'Use another SKU');
    }

    public function test_empty_errors_array_becomes_null(): void
    {
        $this->wrap($this->api()->error('Nope.', 400, []))
            ->assertJsonPath('errors', null);
    }

    public function test_validation_error_from_array(): void
    {
        $this->wrap($this->api()->validationError(['email' => ['The email field is required.']]))
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'The given data was invalid.')
            ->assertJsonPath('errors.email.0', 'The email field is required.');
    }

    public function test_validation_error_from_message_bag(): void
    {
        $bag = new MessageBag(['phone' => ['Invalid phone number.']]);

        $this->wrap($this->api()->validationError($bag, 'Check your input.'))
            ->assertStatus(422)
            ->assertJsonPath('message', 'Check your input.')
            ->assertJsonPath('errors.phone.0', 'Invalid phone number.');
    }

    public function test_validation_error_from_validator(): void
    {
        $validator = Validator::make([], ['name' => 'required']);
        $validator->fails();

        $this->wrap($this->api()->validationError($validator))
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['name']]);
    }

    public function test_not_found(): void
    {
        $this->wrap($this->api()->notFound())
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Resource not found.');

        $this->wrap($this->api()->notFound('Invoice not found.'))
            ->assertJsonPath('message', 'Invoice not found.');
    }

    public function test_unauthorized(): void
    {
        $this->wrap($this->api()->unauthorized())
            ->assertUnauthorized()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Unauthenticated.');
    }

    public function test_forbidden(): void
    {
        $this->wrap($this->api()->forbidden('Admins only.'))
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Admins only.');
    }

    public function test_keys_can_be_renamed(): void
    {
        config()->set('api-response.keys', [
            'success' => 'status',
            'message' => 'msg',
            'data' => 'result',
        ]);

        $this->wrap($this->api()->success(['ok' => 1], 'Done.'))
            ->assertExactJson([
                'status' => true,
                'msg' => 'Done.',
                'result' => ['ok' => 1],
                'errors' => null,
                'meta' => null,
            ]);
    }

    public function test_a_key_set_to_null_is_removed(): void
    {
        config()->set('api-response.keys.meta', null);

        $json = $this->wrap($this->api()->success(['a' => 1], null, 200, ['ignored' => true]))->json();

        $this->assertArrayNotHasKey('meta', $json);
        $this->assertSame(['success', 'message', 'data', 'errors'], array_keys($json));
    }

    public function test_null_keys_can_be_omitted(): void
    {
        config()->set('api-response.omit_null', true);

        $this->wrap($this->api()->success(['id' => 1]))
            ->assertExactJson(['success' => true, 'data' => ['id' => 1]]);

        $this->wrap($this->api()->error('Bad.', 400, ['x' => ['y']]))
            ->assertExactJson(['success' => false, 'message' => 'Bad.', 'errors' => ['x' => ['y']]]);
    }

    public function test_omit_null_keeps_false_zero_and_empty_string(): void
    {
        config()->set('api-response.omit_null', true);

        $this->wrap($this->api()->success(0, ''))
            ->assertExactJson(['success' => true, 'message' => '', 'data' => 0]);
    }

    public function test_default_messages_are_configurable(): void
    {
        config()->set('api-response.messages.not_found', 'Nothing here.');
        config()->set('api-response.messages.success', 'OK');

        $this->wrap($this->api()->notFound())->assertJsonPath('message', 'Nothing here.');
        $this->wrap($this->api()->success())->assertJsonPath('message', 'OK');
    }

    public function test_json_options_are_applied(): void
    {
        config()->set('api-response.json_options', JSON_UNESCAPED_UNICODE);

        $content = (string) $this->api()->success(['city' => 'کراچی'])->getContent();

        $this->assertStringContainsString('کراچی', $content);
    }

    public function test_it_can_be_used_without_the_container(): void
    {
        $api = new ApiResponse(['keys' => ['success' => 'ok'], 'omit_null' => true]);

        $this->assertSame(['ok' => true, 'data' => [1]], $api->success([1])->getData(true));
    }

    public function test_partial_config_keeps_defaults_for_missing_entries(): void
    {
        $api = new ApiResponse(['messages' => ['forbidden' => 'No.']]);

        $this->assertSame('No.', $api->message('forbidden'));
        $this->assertSame('Resource not found.', $api->message('not_found'));
        $this->assertSame('success', $api->config()['keys']['success']);
    }
}
