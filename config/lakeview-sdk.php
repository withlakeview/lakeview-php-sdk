<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Base URL
    |--------------------------------------------------------------------------
    |
    | The base URL of the Lakeview public API, version included. Every request
    | path is relative to it, so the API version is set here and nowhere else.
    |
    */

    'base_url' => env('LAKEVIEW_SDK_BASE_URL', 'https://withlakeview.com/api/v1'),

    /*
    |--------------------------------------------------------------------------
    | API Token
    |--------------------------------------------------------------------------
    |
    | The API Token, sent as a Bearer token on every request. Left null, requests
    | go out without one and the API answers 401.
    |
    */

    'token' => env('LAKEVIEW_SDK_TOKEN'),

    /*
    |--------------------------------------------------------------------------
    | Webhook Verification
    |--------------------------------------------------------------------------
    |
    | The signing secret the VerifyWebhookSignature middleware checks incoming
    | Lakeview webhooks against. To rotate, set a list ['new', 'old'] and
    | remove the old secret once deliveries signed with it have stopped.
    |
    | Lakeview sends `Lakeview-Signature: t=<seconds>,v1=<hex>`, where the hex
    | is hash_hmac('sha256', $seconds.'.'.$rawBody, $secret). A delivery whose
    | time is more than `tolerance` seconds from this server's clock, earlier
    | or later, is refused, so a captured delivery cannot be sent again later.
    |
    | Lakeview also sends hash_hmac('sha256', $rawBody, $secret) in a
    | `Signature` header, which carries no time. A delivery without
    | `Lakeview-Signature` passes on it alone. Set `require_timestamp` to true
    | to refuse such a delivery: without that, someone replaying a captured
    | delivery can leave the timestamped header out.
    |
    */

    'webhook' => [
        'secret' => env('LAKEVIEW_SDK_WEBHOOK_SECRET'),
        'tolerance' => (int) env('LAKEVIEW_SDK_WEBHOOK_TOLERANCE', 300),
        'require_timestamp' => (bool) env('LAKEVIEW_SDK_WEBHOOK_REQUIRE_TIMESTAMP', false),
    ],

];
