<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Http;

use Closure;
use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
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
 * It has a Guzzle client of its own. Tools that record requests, such as Telescope, listen
 * to Saloon and to Laravel's Http client, and would keep the URL.
 *
 * @internal
 */
final readonly class PresignedStorage
{
    private const float CONNECT_TIMEOUT = 10.0;

    /** Seconds for a whole part upload. Long, because a part can be large. A PUT that stalls ends in a timeout, which the caller may retry. */
    private const float UPLOAD_TIMEOUT = 300.0;

    private Client $http;

    public function __construct(?Closure $handler = null)
    {
        $this->http = new Client([
            'handler' => HandlerStack::create($handler),
            'allow_redirects' => false,
            'http_errors' => false,
            'connect_timeout' => self::CONNECT_TIMEOUT,
            'timeout' => self::UPLOAD_TIMEOUT,
        ]);
    }

    /**
     * Returns the ETag exactly as storage sent it, quotes included, because finalize expects
     * it unchanged. A blank ETag throws, because the finalize call needs a real ETag for every part.
     *
     * @throws LakeviewException A `storage` error; retryable after no answer, a 5xx, a 408 or a 429.
     */
    public function put(#[SensitiveParameter] string $url, StreamInterface $body, int $contentLength): string
    {
        $safeUrl = self::scrub($url);

        try {
            $response = $this->http->request('PUT', $url, [
                'headers' => ['Content-Length' => (string) $contentLength, 'Content-Type' => 'application/octet-stream'],
                'body' => $body,
            ]);
        } catch (Throwable $exception) {
            throw self::failure("Storage PUT to {$safeUrl} failed before a response was received (".$exception::class.').');
        }

        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            throw self::failure("Storage PUT to {$safeUrl} failed with HTTP {$status}.", $status);
        }

        $etag = $response->getHeaderLine('ETag');

        if ($etag === '') {
            throw self::failure("Storage PUT to {$safeUrl} returned no ETag header.", $status);
        }

        return $etag;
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
