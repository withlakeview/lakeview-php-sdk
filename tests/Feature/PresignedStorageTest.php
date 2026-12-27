<?php

declare(strict_types=1);

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request as PsrRequest;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Events\ConnectionFailed;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Lakeview\Sdk\Http\PresignedStorage;
use Lakeview\Sdk\LakeviewException;
use Psr\Http\Message\RequestInterface;

const SIGNED_URL = 'https://storage.test/obj?X-Amz-Signature=deadbeef&X-Amz-Credential=key/20260101';

/**
 * Captures the Guzzle options of every storage request, which the Http fake
 * hands to stub callbacks but never records.
 *
 * @param  Closure(Request): mixed  $respond
 */
function fakeStorageCapturingOptions(Closure $respond): ArrayObject
{
    $captured = new ArrayObject;

    Http::fake(['storage.test/*' => static function (Request $request, array $options) use ($captured, $respond): mixed {
        $captured->append($options);

        return $respond($request);
    }]);

    return $captured;
}

function catchStoragePutFailure(string $url = 'https://storage.test/p/1'): LakeviewException
{
    try {
        PresignedStorage::put($url, Utils::streamFor('abcd'), 4);
    } catch (LakeviewException $exception) {
        return $exception;
    }

    throw new RuntimeException('Expected the storage PUT to fail.');
}

function connectFault(Request $request): never
{
    throw new ConnectException('Connection timed out', new PsrRequest($request->method(), $request->url()));
}

it('PUTs the body with its length, binary content type, timeouts and no redirects, returning the ETag verbatim', function (): void {
    $options = fakeStorageCapturingOptions(static fn (): mixed => Http::response('', 200, ['ETag' => '"etag-xyz"']));

    $etag = PresignedStorage::put('https://storage.test/p/1', Utils::streamFor('abcd'), 4);

    expect($etag)->toBe('"etag-xyz"')
        ->and($options[0]['connect_timeout'])->toBe(10.0)
        ->and($options[0]['timeout'])->toBe(300.0)
        ->and($options[0]['allow_redirects'])->toBeFalse();

    Http::assertSent(static fn (Request $request): bool => $request->method() === 'PUT'
        && $request->header('Content-Length') === ['4']
        && $request->header('Content-Type') === ['application/octet-stream']
        && $request->body() === 'abcd');
});

it('fails a PUT whose response carries no ETag, keeping the status', function (): void {
    Http::fake(['storage.test/*' => Http::response('', 200)]);

    $caught = catchStoragePutFailure();

    expect($caught->kind)->toBe('storage')
        ->and($caught->status)->toBe(200)
        ->and($caught->getMessage())->toContain('no ETag');
});

it('classifies a failed PUT by its status', function (?int $status, bool $retryable): void {
    fakeStorageCapturingOptions(static fn (Request $request): mixed => $status === null
        ? connectFault($request)
        : Http::response('', $status, ['ETag' => '"part-1"']));

    $caught = catchStoragePutFailure();

    expect($caught->kind)->toBe('storage')
        ->and($caught->status)->toBe($status)
        ->and($caught->retryable)->toBe($retryable);
})->with([
    'redirect, which is not followed' => [307, false],
    'expired URL' => [403, false],
    'request timeout' => [408, true],
    'too many requests' => [429, true],
    'throttled' => [503, true],
    'transport fault' => [null, true],
]);

it('never leaks the presigned query into exception text or the cause chain', function (string $scenario): void {
    fakeStorageCapturingOptions(static fn (Request $request): mixed => match ($scenario) {
        'transport fault' => connectFault($request),
        'unexpected error' => throw new LogicException('Failed on '.$request->url()),
        'blank etag' => Http::response('', 200, ['ETag' => '']),
        default => Http::response('denied', 403),
    });

    $caught = catchStoragePutFailure(SIGNED_URL);

    expect($caught->getMessage())->toContain('https://storage.test/obj')
        ->and($caught->getMessage())->not->toContain('?')
        ->and($caught->getMessage())->not->toContain('X-Amz-Signature')
        ->and($caught->getPrevious())->toBeNull();
})->with(['transport fault', 'unexpected error', 'blank etag', 'denied']);

/**
 * Records every Http client event and global middleware call, which is where Telescope,
 * Nightwatch and Pulse read a request's URL.
 */
function observeHttpClient(): ArrayObject
{
    $observed = new ArrayObject;

    Event::listen(
        [RequestSending::class, ResponseReceived::class, ConnectionFailed::class],
        static fn (object $event): mixed => $observed->append($event::class),
    );
    Http::globalRequestMiddleware(static function (RequestInterface $request) use ($observed): RequestInterface {
        $observed->append('global middleware');

        return $request;
    });

    return $observed;
}

it('hides the transfer from Http event listeners and global middleware, which would record the presigned URL', function (Closure $respond, Closure $transfer): void {
    $observed = observeHttpClient();
    Http::fake(['storage.test/*' => $respond]);

    $transfer();

    expect($observed->getArrayCopy())->toBe([]);
})->with([
    'put' => [
        static fn (): mixed => Http::response('', 200, ['ETag' => '"etag"']),
        static fn (): string => PresignedStorage::put(SIGNED_URL, Utils::streamFor('abcd'), 4),
    ],
    'put transport fault' => [
        connectFault(...),
        static fn (): Throwable => catchStoragePutFailure(SIGNED_URL),
    ],
]);

it('gives the app its Http observers back once a transfer fails', function (): void {
    $observed = observeHttpClient();
    Http::fake(['storage.test/*' => connectFault(...), 'app.test/*' => connectFault(...)]);

    catchStoragePutFailure(SIGNED_URL);

    expect(static fn (): mixed => Http::get('https://app.test/ping'))->toThrow(ConnectionException::class)
        ->and($observed->getArrayCopy())->toBe(['global middleware', RequestSending::class, ConnectionFailed::class]);
});
