<?php

declare(strict_types=1);

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

/**
 * A storage handler that answers each PUT with the next ETag (`put-etag-1`, `put-etag-2`, ...).
 * A URL listed in `$failuresByUrl` fails that many times first, with `$failureStatus`, or as
 * a refused connection when it is null.
 *
 * @param  array<string, int>  $failuresByUrl
 * @return Closure(RequestInterface): PromiseInterface
 */
function fakeStorage(array $failuresByUrl = [], ?int $failureStatus = 503): Closure
{
    $etags = 0;
    $log = storageLog();
    $log->exchangeArray([]);

    return static function (RequestInterface $request) use (&$failuresByUrl, $failureStatus, &$etags, $log): PromiseInterface {
        $url = (string) $request->getUri();
        $fails = ($failuresByUrl[$url] ?? 0) > 0;
        $log[] = ['request' => $request, 'stored' => ! $fails];

        if (! $fails) {
            return Create::promiseFor(new Response(200, ['ETag' => 'put-etag-'.(++$etags)]));
        }

        $failuresByUrl[$url]--;

        return $failureStatus === null
            ? throw new ConnectException("cURL error 7: refused for {$url}", $request)
            : Create::promiseFor(new Response($failureStatus));
    };
}

/** @return ArrayObject<int, array{request: RequestInterface, stored: bool}> */
function storageLog(): ArrayObject
{
    static $log = new ArrayObject;

    return $log;
}

/** Every storage request sent, refused ones included. */
function storageAttempts(): int
{
    return count(storageLog());
}

/**
 * Storage requests that succeeded, in the order they were sent.
 *
 * @return list<array{contentLength: int, content: string, streamClass: class-string, streamSize: int|null}>
 */
function storageCalls(): array
{
    $stored = array_filter(storageLog()->getArrayCopy(), static fn (array $sent): bool => $sent['stored']);

    return array_map(static function (array $sent): array {
        $body = $sent['request']->getBody();

        return [
            'contentLength' => (int) $sent['request']->getHeaderLine('Content-Length'),
            'content' => (string) $body,
            'streamClass' => $body::class,
            'streamSize' => $body->getSize(),
        ];
    }, array_values($stored));
}

/**
 * A 10-byte temp file split into 3 parts at part_size 4 → 4 / 4 / 2 bytes.
 */
function tempUploadFile(string $content = '0123456789', string $suffix = '.mp4'): string
{
    $path = sys_get_temp_dir().'/lkv-upload-'.bin2hex(random_bytes(6)).$suffix;
    file_put_contents($path, $content);
    register_shutdown_function(static fn (): bool => @unlink($path));

    return $path;
}

/**
 * The answer that starts or resumes an Upload Session for the 10-byte file: the session, with
 * an upload URL for each part still to send and the parts the server already has.
 *
 * @param  list<int>  $presignedPartNumbers
 * @param  list<array{part_number: int, etag: string}>  $completedParts
 * @return array<string, mixed>
 */
function uploadSessionEnvelope(array $presignedPartNumbers, array $completedParts = [], int $partSize = 4, int $totalParts = 3, string $purpose = 'video'): array
{
    return ['data' => [
        'id' => 'u-1',
        'type' => 'upload-sessions',
        'attributes' => [
            'purpose' => $purpose,
            'target_video_id' => null,
            'file_name' => 'clip.mp4',
            'content_type' => 'video/mp4',
            'file_size' => 10,
            'part_size' => $partSize,
            'total_parts' => $totalParts,
            'status' => 'uploading',
            'video_id' => null,
            'team_id' => '42',
            'created_by' => ['type' => 'api_key', 'id' => '7'],
            'presigned_urls' => array_map(static fn (int $n): array => [
                'part_number' => $n,
                'url' => "https://storage.test/uploads/u-1/parts/{$n}",
            ], $presignedPartNumbers),
            'completed_parts' => $completedParts,
            'created_at' => '2025-01-01T00:00:00Z',
            'updated_at' => '2025-01-01T00:00:00Z',
        ],
    ]];
}
