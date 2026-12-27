<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Http;

use Closure;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use Lakeview\Sdk\LakeviewException;
use Psr\Http\Message\StreamInterface;
use SensitiveParameter;
use Throwable;

/**
 * Uploads through presigned storage URLs. A URL's query string is a working
 * credential: whoever holds it can overwrite the object. So it never appears in
 * exception text. A transport error is never rethrown or chained as `previous` either,
 * because its message and stack frames carry the full URL.
 *
 * @internal
 */
final class PresignedStorage
{
    private const float CONNECT_TIMEOUT = 10.0;

    /** Seconds for a whole part upload. Long, because a part can be large. A PUT that stalls ends in a timeout, which the caller may retry. */
    private const float UPLOAD_TIMEOUT = 300.0;

    /**
     * Returns the ETag exactly as storage sent it, quotes included, because finalize expects
     * it unchanged. A blank ETag throws, because the finalize call needs a real ETag for every part.
     *
     * @throws LakeviewException A `storage` error; retryable after no answer, a 5xx, a 408 or a 429.
     */
    public static function put(#[SensitiveParameter] string $url, StreamInterface $body, int $contentLength): string
    {
        $safeUrl = self::scrub($url);

        try {
            $response = self::unobserved(static fn (Factory $http): Response => $http->withoutRedirecting()
                ->withOptions(['connect_timeout' => self::CONNECT_TIMEOUT, 'timeout' => self::UPLOAD_TIMEOUT])
                ->withHeaders(['Content-Length' => (string) $contentLength])
                ->withBody($body, 'application/octet-stream')
                ->put($url));
        } catch (Throwable $exception) {
            throw self::failure("Storage PUT to {$safeUrl} failed before a response was received (".$exception::class.').');
        }

        if (! $response->successful()) {
            throw self::failure("Storage PUT to {$safeUrl} failed with HTTP {$response->status()}.", $response->status());
        }

        $etag = $response->header('ETag');

        if ($etag === '') {
            throw self::failure("Storage PUT to {$safeUrl} returned no ETag header.", $response->status());
        }

        return $etag;
    }

    /**
     * Laravel's Http client hands every request, URL included, to event listeners (Telescope) and
     * global middleware (Nightwatch, Pulse), which would record the credential. So the transfer
     * runs with the factory's event dispatcher, global middleware and global options removed.
     * `Http::fake()` and the request recorder live on the same factory, so tests still work.
     * Build the request inside `$send`: global settings are copied into a request when it is created.
     *
     * A script that builds the client itself has no Laravel application, and there the Http
     * facade has no factory behind it. Such a script gets a factory of its own, which nothing observes.
     *
     * @param  Closure(Factory): Response  $send
     */
    private static function unobserved(Closure $send): Response
    {
        $factory = Facade::getFacadeApplication() === null ? new Factory : Http::getFacadeRoot();

        return Closure::bind(static function () use ($factory, $send): Response {
            $observers = [$factory->dispatcher, $factory->globalMiddleware, $factory->globalOptions];
            [$factory->dispatcher, $factory->globalMiddleware, $factory->globalOptions] = [null, [], []];

            try {
                return $send($factory);
            } finally {
                [$factory->dispatcher, $factory->globalMiddleware, $factory->globalOptions] = $observers;
            }
        }, null, Factory::class)();
    }

    /** A 403 is never tried again: it usually means the URL expired, and the same URL will keep failing. */
    private static function failure(string $message, ?int $status = null): LakeviewException
    {
        return new LakeviewException($message, 'storage', status: $status, retryable: $status === null || $status >= 500 || $status === 408 || $status === 429);
    }

    /** Keeps only scheme, host and path. Without the signed query, a logged URL can't be used to read or overwrite the object. */
    private static function scrub(#[SensitiveParameter] string $url): string
    {
        return (parse_url($url, PHP_URL_SCHEME) ?? '')
            .'://'.(parse_url($url, PHP_URL_HOST) ?? '')
            .(parse_url($url, PHP_URL_PATH) ?? '');
    }
}
