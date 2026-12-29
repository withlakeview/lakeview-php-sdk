<?php

declare(strict_types=1);

use Lakeview\Sdk\Webhook;

// The shared conformance cases cover the signature rules. Here is what only PHP callers can do.

const WEBHOOK_BODY = '{"event":"operation.succeeded","data":{}}';

it('reads the headers in the shapes PHP frameworks give them', function (array $headers): void {
    expect(Webhook::verify('test-secret', WEBHOOK_BODY, $headers, requireTimestamp: false))->toBeTrue()
        ->and(Webhook::verify('other-secret', WEBHOOK_BODY, $headers, requireTimestamp: false))->toBeFalse();
})->with(function (): array {
    $signature = hash_hmac('sha256', WEBHOOK_BODY, 'test-secret');

    return [
        'getallheaders()' => [['Signature' => $signature]],
        'lower-case names' => [['signature' => $signature]],
        'a list of values' => [['Signature' => [$signature]]],
        'a list without the timestamped one' => [['signature' => [$signature], 'lakeview-signature' => [null]]],
    ];
});

it('lets a timestamped header decide in every shape', function (array $timestamped): void {
    $signature = hash_hmac('sha256', WEBHOOK_BODY, 'test-secret');

    expect(Webhook::verify('test-secret', WEBHOOK_BODY, ['Signature' => $signature, ...$timestamped]))->toBeFalse();
})->with([
    'a string' => [['LAKEVIEW-SIGNATURE' => 't=1,v1=bad']],
    'a list' => [['lakeview-signature' => ['t=1,v1=bad']]],
]);

it('refuses every delivery when no secret is usable', function (string|array $secrets): void {
    $headers = ['Signature' => hash_hmac('sha256', WEBHOOK_BODY, '')];

    expect(Webhook::verify($secrets, WEBHOOK_BODY, $headers, requireTimestamp: false))->toBeFalse();
})->with([
    'an empty string' => [''],
    'a list of empty entries' => [['', null, false]],
]);

it('uses hash_equals for constant-time comparison rather than raw equality operators', function (): void {
    $source = file_get_contents(dirname(__DIR__, 2).'/src/Webhook.php');

    expect($source)
        ->toContain('hash_equals($expected, $signature)')
        ->not->toMatch('/\$expected\s*[!=]==?\s*\$signature/')
        ->not->toMatch('/\$signature\s*[!=]==?\s*\$expected/');
});
