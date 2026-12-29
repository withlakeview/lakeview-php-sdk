<?php

declare(strict_types=1);

use Lakeview\Sdk\Tests\Support\Conformance\ConformanceCall;
use Lakeview\Sdk\Tests\Support\Conformance\ConformanceCases;
use Lakeview\Sdk\Tests\Support\Conformance\ScriptedHttp;
use Lakeview\Sdk\Tests\Support\TestClock;
use Lakeview\Sdk\Webhook;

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
    if (in_array($case['kind'], ['webhook', 'delivery'], true)) {
        if (isset($case['now'])) {
            TestClock::at(new DateTimeImmutable('@'.$case['now']));
        }
        $headers = ['Signature' => $case['signature'], 'Lakeview-Signature' => $case['timestamped_signature'] ?? null];
        // The webhook cases check Signature alone, which carries no time.
        $requireTimestamp = $case['kind'] === 'webhook' ? false : ($case['require_timestamp'] ?? null);
        $settings = array_filter(
            ['tolerance' => $case['tolerance_seconds'] ?? null, 'requireTimestamp' => $requireTimestamp],
            static fn (int|bool|null $value): bool => $value !== null,
        );

        expect(Webhook::verify($case['secrets'], $case['body'], $headers, ...$settings))->toBe($case['expect']['valid']);

        return;
    }

    $http = new ScriptedHttp($case['exchanges']);
    $http->install();

    $call = new ConformanceCall($case, $http->answerStorage(...));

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
