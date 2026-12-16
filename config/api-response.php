<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Envelope keys
    |--------------------------------------------------------------------------
    |
    | The name used for each key of the JSON envelope. Rename them to match an
    | existing contract (for example "status" instead of "success"), or set a
    | key to null to remove it from every response.
    |
    */

    'keys' => [
        'success' => 'success',
        'message' => 'message',
        'data' => 'data',
        'errors' => 'errors',
        'meta' => 'meta',
    ],

    /*
    |--------------------------------------------------------------------------
    | Omit null keys
    |--------------------------------------------------------------------------
    |
    | When true, top-level keys whose value is null (for example "errors" on a
    | successful response) are left out of the payload. When false, every key
    | is always present so clients can rely on a fixed shape.
    |
    */

    'omit_null' => false,

    /*
    |--------------------------------------------------------------------------
    | Default messages
    |--------------------------------------------------------------------------
    |
    | Used when a method is called without an explicit message, and by the
    | exception renderer. Set any of them to null to send a null message.
    |
    */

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

    /*
    |--------------------------------------------------------------------------
    | Pagination meta key
    |--------------------------------------------------------------------------
    |
    | paginated() places page information under this key inside "meta".
    |
    */

    'pagination_key' => 'pagination',

    /*
    |--------------------------------------------------------------------------
    | JSON encoding options
    |--------------------------------------------------------------------------
    |
    | Flags passed to json_encode(), e.g. JSON_UNESCAPED_UNICODE so Urdu or
    | Arabic text is sent as-is instead of \u escape sequences.
    |
    */

    'json_options' => 0,

    /*
    |--------------------------------------------------------------------------
    | Response macro
    |--------------------------------------------------------------------------
    |
    | Registers response()->api(), which returns the ApiResponse builder.
    |
    */

    'macro' => true,

    /*
    |--------------------------------------------------------------------------
    | Exception rendering
    |--------------------------------------------------------------------------
    |
    | Only used when ApiExceptionRenderer::register() is called from
    | bootstrap/app.php. Requests that expect JSON are always rendered;
    | requests whose path matches one of these patterns are rendered too.
    |
    */

    'exceptions' => [
        'paths' => ['api/*'],
    ],

];
