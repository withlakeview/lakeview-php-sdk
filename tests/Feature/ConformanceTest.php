<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Route;
use Lakeview\Sdk\Http\Middleware\VerifyWebhookSignature;
use Lakeview\Sdk\Tests\Support\Conformance\ConformanceCall;
use Lakeview\Sdk\Tests\Support\Conformance\ConformanceCases;
use Lakeview\Sdk\Tests\Support\Conformance\ScriptedHttp;

afterEach(fn () => ScriptedHttp::uninstall());

/** Orders the keys of every object in a value, so the order a case writes them in does not matter. */
function keySorted(mixed $value): mixed
{
    if (! is_array($value)) {
        return $value;
    }

    $value = array_map(keySorted(...), $value);

    if (! array_is_list($value)) {
        ksort($value);
    }

    return $value;
}

/**
 * The Lakeview SDKs in other languages run the same cases, so a case that passes here
 * describes behaviour they all share. `conformance/README.md` defines the case format.
 */
it('behaves as the shared conformance case says', function (array $case): void {
    if ($case['kind'] === 'webhook') {
        config()->set('lakeview-sdk.webhook.secret', $case['secrets']);
        Route::post('/conformance-webhook', fn (): string => 'ok')->middleware(VerifyWebhookSignature::class);

        $headers = $case['signature'] === null ? [] : ['HTTP_SIGNATURE' => $case['signature']];
        $status = $this->call('POST', '/conformance-webhook', [], [], [], $headers, $case['body'])->status();

        // A refusal is the middleware's 403. Any other status means it broke, which is not a refusal.
        expect($status)->toBe($case['expect']['valid'] ? 200 : 403);

        return;
    }

    if ($case['kind'] === 'delivery') {
        config()->set('lakeview-sdk.webhook.secret', $case['secrets']);
        config()->set('lakeview-sdk.webhook.tolerance', $case['tolerance_seconds'] ?? config('lakeview-sdk.webhook.tolerance'));
        config()->set('lakeview-sdk.webhook.require_timestamp', $case['require_timestamp'] ?? config('lakeview-sdk.webhook.require_timestamp'));
        Route::post('/conformance-delivery', fn (): string => 'ok')->middleware(VerifyWebhookSignature::class);
        $this->travelTo(Date::createFromTimestamp($case['now']));

        $headers = array_filter(
            ['HTTP_SIGNATURE' => $case['signature'], 'HTTP_LAKEVIEW_SIGNATURE' => $case['timestamped_signature']],
            fn (?string $value): bool => $value !== null,
        );
        $status = $this->call('POST', '/conformance-delivery', [], [], [], $headers, $case['body'])->status();

        expect($status)->toBe($case['expect']['valid'] ? 200 : 403);

        return;
    }

    $http = new ScriptedHttp($case['exchanges']);
    $http->install();

    $call = new ConformanceCall($case);

    try {
        $outcome = $call->run();
    } finally {
        $call->cleanUp();
    }

    $expect = $case['expect'];

    expect($http->problems())->toBe([]);

    if (array_key_exists('error', $expect)) {
        expect(array_key_exists('error', $outcome))->toBeTrue('The call returned, but the case expects an error.')
            ->and(keySorted(array_intersect_key($outcome['error'], $expect['error'])))->toBe(keySorted($expect['error']));
    } else {
        expect(array_key_exists('error', $outcome))->toBeFalse('The case expects a result, but the call failed: '.json_encode($outcome['error'] ?? null))
            ->and(keySorted($outcome['result']))->toBe(keySorted($expect['result']));
    }

    if (array_key_exists('progress', $expect)) {
        expect(keySorted($outcome['progress']))->toBe(keySorted($expect['progress']));
    }
})->with(fn (): array => ConformanceCases::all());
