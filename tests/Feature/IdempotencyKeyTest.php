<?php

declare(strict_types=1);

use Lakeview\Sdk\Lakeview;
use Lakeview\Sdk\LakeviewException;
use Lakeview\Sdk\Requests\Capabilities\ListRequest;
use Lakeview\Sdk\Requests\Uploads\CreateSessionRequest;
use Lakeview\Sdk\Tests\Support\OpenApiSpec;
use Saloon\Http\Faking\MockResponse;

const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

function idempotencyCreateBody(): array
{
    return [
        'file_name' => 'demo.mp4',
        'file_size' => 8_388_608,
        'content_type' => 'video/mp4',
    ];
}

it('stamps an Idempotency-Key on a mutating request', function (): void {
    $mock = OpenApiSpec::fake();

    fakeConnector()->send(new CreateSessionRequest(idempotencyCreateBody()));

    expect($mock->getLastPendingRequest()->headers()->get('Idempotency-Key'))->toMatch(UUID_PATTERN);
});

it('does not stamp an Idempotency-Key on a read request', function (): void {
    $mock = OpenApiSpec::fake();

    fakeConnector()->send(new ListRequest);

    expect($mock->getLastPendingRequest()->headers()->get('Idempotency-Key'))->toBeNull();
});

it('resends the same Idempotency-Key when a mutating request is retried', function (): void {
    $mock = fakeLakeview([
        MockResponse::make(['errors' => []], 503),
        MockResponse::make(OpenApiSpec::answer('v1.uploads.store')[1], 201),
    ]);

    // tries: 2 so the 503 retries once and the 201 succeeds.
    $connector = fakeConnector(tries: 2, retryInterval: 0);
    $connector->send(new CreateSessionRequest(idempotencyCreateBody()));

    $recorded = $mock->getRecordedResponses();

    expect($recorded)->toHaveCount(2);

    $firstKey = $recorded[0]->getPendingRequest()->headers()->get('Idempotency-Key');
    $secondKey = $recorded[1]->getPendingRequest()->headers()->get('Idempotency-Key');

    expect($firstKey)->toMatch(UUID_PATTERN)
        ->and($secondKey)->toBe($firstKey);
});

it('mints a distinct Idempotency-Key per request instance', function (): void {
    $mock = OpenApiSpec::fake();
    $connector = fakeConnector();

    $connector->send(new CreateSessionRequest(idempotencyCreateBody()));
    $first = $mock->getLastPendingRequest()->headers()->get('Idempotency-Key');
    $connector->send(new CreateSessionRequest(idempotencyCreateBody()));
    $second = $mock->getLastPendingRequest()->headers()->get('Idempotency-Key');

    expect($first)->toMatch(UUID_PATTERN)
        ->and($second)->toMatch(UUID_PATTERN)
        ->and($first)->not->toBe($second);
});

it('sends the Idempotency-Key the caller sets', function (): void {
    $mock = OpenApiSpec::fake();

    (new Lakeview('https://example.test/api/v1', 'tok'))->liveEvents()->createRegistration(
        'le-1',
        ['first_name' => 'Ada', 'last_name' => 'Lovelace', 'email' => 'ada@example.com'],
        idempotencyKey: 'key-1',
    );

    expect($mock->getLastPendingRequest()->headers()->get('Idempotency-Key'))->toBe('key-1');
});

it('refuses a key of the caller that is only spaces, before anything is sent', function (): void {
    $mock = OpenApiSpec::fake();
    $lakeview = new Lakeview('https://example.test/api/v1', 'tok');

    expect(fn () => $lakeview->videos()->delete('vid-1', idempotencyKey: '   '))
        ->toThrow(function (LakeviewException $exception): void {
            expect($exception->kind)->toBe('invalid_argument');
        });

    $mock->assertNothingSent();
});
