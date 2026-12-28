<?php

declare(strict_types=1);

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use Lakeview\Sdk\Http\PresignedStorage;
use Lakeview\Sdk\LakeviewException;
use Psr\Http\Message\RequestInterface;

const SIGNED_URL = 'https://storage.test/obj?X-Amz-Signature=deadbeef&X-Amz-Credential=key/20260101';

/** @param  Response|callable(RequestInterface): never  $answer */
function catchStoragePutFailure(Response|callable $answer, string $url = 'https://storage.test/p/1'): LakeviewException
{
    try {
        (new PresignedStorage((new MockHandler([$answer]))(...)))->put($url, Utils::streamFor('abcd'), 4);
    } catch (LakeviewException $exception) {
        return $exception;
    }

    throw new RuntimeException('Expected the storage PUT to fail.');
}

function connectFault(RequestInterface $request): never
{
    throw new ConnectException('Connection timed out for '.$request->getUri(), $request);
}

it('PUTs the body with its length, binary content type, timeouts and no redirects, returning the ETag verbatim', function (): void {
    $handler = new MockHandler([new Response(200, ['ETag' => '"etag-xyz"'])]);

    $etag = (new PresignedStorage($handler(...)))->put('https://storage.test/p/1', Utils::streamFor('abcd'), 4);

    $request = $handler->getLastRequest();
    expect($etag)->toBe('"etag-xyz"')
        ->and($handler->getLastOptions())->toMatchArray(['connect_timeout' => 10.0, 'timeout' => 300.0, 'allow_redirects' => false])
        ->and($request->getMethod())->toBe('PUT')
        ->and($request->getHeader('Content-Length'))->toBe(['4'])
        ->and($request->getHeader('Content-Type'))->toBe(['application/octet-stream'])
        ->and($request->hasHeader('Authorization'))->toBeFalse()
        ->and((string) $request->getBody())->toBe('abcd');
});

it('fails a PUT whose response carries no ETag, keeping the status', function (): void {
    $caught = catchStoragePutFailure(new Response(200));

    expect($caught->kind)->toBe('storage')
        ->and($caught->status)->toBe(200)
        ->and($caught->getMessage())->toContain('no ETag');
});

it('classifies a failed PUT by its status', function (?int $status, bool $retryable): void {
    $caught = catchStoragePutFailure($status === null ? connectFault(...) : new Response($status, ['ETag' => '"part-1"']));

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

it('never leaks the presigned query into exception text or the cause chain', function (Response|callable $answer): void {
    $caught = catchStoragePutFailure($answer, SIGNED_URL);

    expect($caught->getMessage())->toContain('https://storage.test/obj')
        ->and($caught->getMessage())->not->toContain('?')
        ->and($caught->getMessage())->not->toContain('X-Amz-Signature')
        ->and($caught->getPrevious())->toBeNull();
})->with([
    'transport fault' => [fn (): Closure => connectFault(...)],
    'unexpected error' => [fn (): Closure => static fn (RequestInterface $request): never => throw new LogicException('Failed on '.$request->getUri())],
    'blank etag' => [new Response(200, ['ETag' => ''])],
    'denied' => [new Response(403, [], 'denied')],
]);
