<?php

declare(strict_types=1);

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request as PsrRequest;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Stubs every presigned storage URL: a PUT answers with the next ETag (`put-etag-1`,
 * `put-etag-2`, ...). A URL listed in `$failuresByUrl` fails that many times first, with
 * `$failureStatus`, or as a refused connection when it is null.
 *
 * @param  array<string, int>  $failuresByUrl
 */
function fakeStorage(array $failuresByUrl = [], ?int $failureStatus = 503): void
{
    $etags = 0;
    $attempts = storageAttemptLog();
    $attempts->exchangeArray([]);

    Http::fake(['storage.test/*' => function (Request $request) use (&$failuresByUrl, $failureStatus, &$etags, $attempts) {
        $url = $request->url();
        $attempts[] = $url;

        if (($failuresByUrl[$url] ?? 0) > 0) {
            $failuresByUrl[$url]--;

            if ($failureStatus === null) {
                throw new ConnectException("cURL error 7: refused for {$url}", new PsrRequest($request->method(), $url));
            }

            return Http::response('', $failureStatus);
        }

        return Http::response('', 200, ['ETag' => 'put-etag-'.(++$etags)]);
    }]);
}

/**
 * Http::recorded() only sees requests that got a response, so refused ones are counted here.
 *
 * @return ArrayObject<int, string>
 */
function storageAttemptLog(): ArrayObject
{
    static $log = new ArrayObject;

    return $log;
}

/** Every storage request sent, refused ones included. */
function storageAttempts(): int
{
    return count(storageAttemptLog());
}

/**
 * Storage requests that succeeded, in the order they were sent.
 *
 * @return list<array{url: string, contentLength: int, content: string, streamClass: class-string, streamSize: int|null}>
 */
function storageCalls(): array
{
    return Http::recorded(static fn (Request $request, ?Response $response): bool => $response?->successful() === true)
        ->map(static function (array $pair): array {
            [$request] = $pair;
            $body = $request->toPsrRequest()->getBody();

            return [
                'url' => $request->url(),
                'contentLength' => (int) $request->toPsrRequest()->getHeaderLine('Content-Length'),
                'content' => $request->body(),
                'streamClass' => $body::class,
                'streamSize' => $body->getSize(),
            ];
        })
        ->values()
        ->all();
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
