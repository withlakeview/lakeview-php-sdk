<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\LimitStream;
use Lakeview\Sdk\Data\VideoData;
use Lakeview\Sdk\Lakeview;
use Lakeview\Sdk\LakeviewException;
use Lakeview\Sdk\Requests\AudioTracks\CreateUploadRequest;
use Lakeview\Sdk\Requests\AudioTracks\FinalizeUploadRequest;
use Lakeview\Sdk\Requests\Uploads\CreateSessionRequest;
use Lakeview\Sdk\Requests\Uploads\FinalizeRequest;
use Lakeview\Sdk\Requests\Uploads\ResumeSessionRequest;
use Lakeview\Sdk\Tests\Support\OpenApiSpec;
use Lakeview\Sdk\Upload\MultipartUploader;
use Lakeview\Sdk\Upload\UploadProgress;
use Lakeview\Sdk\Upload\UploadResult;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\Request;

/**
 * Fakes the API for an upload of the 10-byte file and gives the uploader. The session is
 * started with a URL for each of its three parts, unless `$session` says otherwise.
 *
 * @param  array<string, int>  $failuresByUrl
 * @param  ?array<string, mixed>  $session
 */
function uploader(array $failuresByUrl = [], ?int $failureStatus = 503, ?array $session = null): MultipartUploader
{
    $finalized = OpenApiSpec::answer('v1.uploads.finalize')[1];
    $finalized['data']['id'] = 'vid-1';
    $session ??= uploadSessionEnvelope([1, 2, 3]);

    fakeLakeview([
        CreateSessionRequest::class => MockResponse::make($session, 201),
        ResumeSessionRequest::class => MockResponse::make($session, 200),
        FinalizeRequest::class => MockResponse::make($finalized, 201),
    ]);

    return (new Lakeview('https://example.test/api/v1', 'tok', fakeStorage($failuresByUrl, $failureStatus)))->multipartUpload();
}

/**
 * A session the server already holds parts 1 and 2 of.
 *
 * @return array<string, mixed>
 */
function sessionMissingPartThree(): array
{
    return uploadSessionEnvelope([3], [
        ['part_number' => 1, 'etag' => 'srv-etag-1'],
        ['part_number' => 2, 'etag' => 'srv-etag-2'],
    ]);
}

/**
 * The body of the one request of `$class` that was sent.
 *
 * @param  class-string<Request>  $class
 * @return array<string, mixed>
 */
function sentBody(string $class): array
{
    $body = [];
    MockClient::getGlobal()->assertSent(function (Request $request) use ($class, &$body): bool {
        if (! $request instanceof $class) {
            return false;
        }
        $body = $request->body()->all();

        return true;
    });

    return $body;
}

it('runs the full multipart flow from a file path and returns the created Video', function (): void {
    $result = uploader()->start(tempUploadFile(), 'video/mp4');

    expect($result->video)->toBeInstanceOf(VideoData::class)
        ->and($result->video->id)->toBe('vid-1')
        ->and($result->session->id)->toBe('u-1');

    MockClient::getGlobal()->assertSent(CreateSessionRequest::class);
    MockClient::getGlobal()->assertSent(FinalizeRequest::class);
});

it('sends the file name, the file size and the caller\'s content type as it is, whatever the file ending', function (): void {
    $file = tempUploadFile('0123456789', '.bin');
    uploader()->start($file, 'video/webm');

    expect(sentBody(CreateSessionRequest::class))->toBe(['file_name' => basename($file), 'file_size' => 10, 'content_type' => 'video/webm']);
});

it('refuses an empty file before any request is sent', function (): void {
    $uploader = uploader();

    expect(fn (): UploadResult => $uploader->start(tempUploadFile(''), 'video/mp4'))
        ->toThrow(function (LakeviewException $exception): void {
            expect($exception->kind)->toBe('invalid_argument')
                ->and($exception->getMessage())->toContain('missing, unreadable, or empty');
        });

    MockClient::getGlobal()->assertNothingSent();
});

it('splits the file into one PUT per part with the correct byte windows', function (): void {
    uploader()->start(tempUploadFile('0123456789'), 'video/mp4');

    // Full parts then the remainder: 4 / 4 / 2.
    expect(array_column(storageCalls(), 'contentLength'))->toBe([4, 4, 2])
        ->and(array_column(storageCalls(), 'content'))->toBe(['0123', '4567', '89']);
});

it('reads part_size from the session rather than hardcoding it', function (): void {
    // part_size 7 over a 10-byte file → 2 parts of 7 / 3.
    uploader(session: uploadSessionEnvelope([1, 2], partSize: 7, totalParts: 2))->start(tempUploadFile('0123456789'), 'video/mp4');

    expect(array_column(storageCalls(), 'contentLength'))->toBe([7, 3])
        ->and(array_column(storageCalls(), 'content'))->toBe(['0123456', '789']);
});

it('finalizes with an ascending, complete part manifest and the required source_metadata key', function (): void {
    uploader()->start(tempUploadFile(), 'video/mp4');

    expect(sentBody(FinalizeRequest::class))->toBe([
        'parts' => [
            ['part_number' => 1, 'etag' => 'put-etag-1'],
            ['part_number' => 2, 'etag' => 'put-etag-2'],
            ['part_number' => 3, 'etag' => 'put-etag-3'],
        ],
        'source_metadata' => ['duration_seconds' => null, 'resolution_width' => null, 'resolution_height' => null],
    ]);
});

it('merges caller source_metadata and folder_id into the finalize body', function (): void {
    uploader()->start(
        tempUploadFile(),
        'video/mp4',
        sourceMetadata: ['duration_seconds' => 12, 'probe_metadata' => ['codec' => 'h264']],
        folderId: '99',
    );

    $body = sentBody(FinalizeRequest::class);

    expect($body['source_metadata'])->toBe(['duration_seconds' => 12, 'resolution_width' => null, 'resolution_height' => null, 'probe_metadata' => ['codec' => 'h264']])
        ->and($body['folder_id'])->toBe('99');
});

it('resumes by uploading only the missing parts and finalizes the full manifest', function (): void {
    $result = uploader(session: sessionMissingPartThree())->resume('u-1', tempUploadFile());

    // Only the missing part 3 is PUT.
    expect(storageCalls())->toHaveCount(1)
        ->and(storageCalls()[0]['content'])->toBe('89')
        ->and($result->video->id)->toBe('vid-1')
        // All three parts in order, with the ETags the server sent for the parts it already had.
        ->and(sentBody(FinalizeRequest::class)['parts'])->toBe([
            ['part_number' => 1, 'etag' => 'srv-etag-1'],
            ['part_number' => 2, 'etag' => 'srv-etag-2'],
            ['part_number' => 3, 'etag' => 'put-etag-1'],
        ]);
});

it('fires byte-level progress after each part, ending at the file size', function (): void {
    /** @var list<UploadProgress> $events */
    $events = [];

    uploader()->start(tempUploadFile(), 'video/mp4', onProgress: function (UploadProgress $progress) use (&$events): void {
        $events[] = $progress;
    });

    expect(array_map(fn (UploadProgress $p): array => [$p->bytesUploaded, $p->totalBytes, $p->partsCompleted, $p->totalParts], $events))
        ->toBe([[4, 10, 1, 3], [8, 10, 2, 3], [10, 10, 3, 3]]);
});

it('reports resume progress that includes the already-stored bytes', function (): void {
    /** @var list<UploadProgress> $events */
    $events = [];

    uploader(session: sessionMissingPartThree())->resume('u-1', tempUploadFile(), onProgress: function (UploadProgress $progress) use (&$events): void {
        $events[] = $progress;
    });

    // One event, for part 3, but the byte count already credits parts 1 and 2.
    expect(array_map(fn (UploadProgress $p): array => [$p->bytesUploaded, $p->totalBytes, $p->partsCompleted, $p->totalParts], $events))
        ->toBe([[10, 10, 3, 3]]);
});

it('retries a part that storage fails twice, and completes', function (?int $failureStatus): void {
    $result = uploader(['https://storage.test/uploads/u-1/parts/2' => 2], $failureStatus)->start(tempUploadFile(), 'video/mp4');

    expect($result->video)->not->toBeNull()
        ->and(storageCalls())->toHaveCount(3)
        // 1 (part 1) + 3 (part 2, two failures + success) + 1 (part 3) = 5 attempts.
        ->and(storageAttempts())->toBe(5)
        // The wait doubles between tries.
        ->and($this->pauses())->toBe([100, 200]);
})->with([
    'a 503' => [503],
    'no answer at all' => [null],
]);

it('gives up on a part that keeps failing, and never finalizes', function (int $failureStatus, int $attempts): void {
    $uploader = uploader(['https://storage.test/uploads/u-1/parts/1' => 99], $failureStatus);

    expect(fn (): UploadResult => $uploader->start(tempUploadFile(), 'video/mp4'))
        ->toThrow(function (LakeviewException $exception) use ($failureStatus): void {
            expect([$exception->kind, $exception->status])->toBe(['storage', $failureStatus])
                ->and($exception->uploadSessionId)->toBe('u-1');
        });

    expect(storageAttempts())->toBe($attempts)
        ->and(storageCalls())->toBeEmpty();

    MockClient::getGlobal()->assertNotSent(FinalizeRequest::class);
})->with([
    'after three tries of a 503' => [503, 3],
    // An expired upload URL gives a 403 that will not change: one try, then give up.
    'after one try of a 403' => [403, 1],
]);

it('keeps the Upload Session id and advice when finalize fails', function (string $purpose, string $create, string $finalize, Closure $upload): void {
    fakeLakeview([
        $create => MockResponse::make(uploadSessionEnvelope([1, 2, 3], purpose: $purpose), 201),
        $finalize => MockResponse::make(['errors' => [['code' => 'service_unavailable']]], 503),
    ]);
    $lakeview = new Lakeview('https://example.test/api/v1', 'tok', fakeStorage());

    expect(fn (): mixed => $upload($lakeview->multipartUpload()))
        ->toThrow(function (LakeviewException $exception): void {
            expect($exception->uploadSessionId)->toBe('u-1')
                ->and($exception->kind)->toBe('service_unavailable')
                ->and($exception->getMessage())->toContain("uploads()->get('u-1')");
        });
})->with([
    'Video' => ['video', CreateSessionRequest::class, FinalizeRequest::class, static fn (MultipartUploader $uploader): UploadResult => $uploader->start(tempUploadFile(), 'video/mp4')],
    'Audio Track' => ['audio_track', CreateUploadRequest::class, FinalizeUploadRequest::class, static fn (MultipartUploader $uploader): mixed => $uploader->audioTrack('vid-1', tempUploadFile('0123456789', '.mp3'), 'audio/mpeg', 95)],
]);

it('streams each part as a windowed LimitStream sized to the part, not the whole file', function (): void {
    uploader()->start(tempUploadFile(), 'video/mp4');

    foreach (storageCalls() as $call) {
        expect($call['streamClass'])->toBe(LimitStream::class)
            ->and($call['streamSize'])->toBe($call['contentLength']);
    }

    // The largest stream handed over is one part (4 bytes), never the 10-byte file.
    expect(max(array_column(storageCalls(), 'streamSize')))->toBe(4);
});

it('refuses a file that is not the size its session was started for, before any part goes up', function (): void {
    $uploader = uploader();

    expect(fn (): UploadResult => $uploader->resume('u-1', tempUploadFile('0123')))
        ->toThrow(LakeviewException::class, 'is 4 bytes, but its Upload Session was started for 10');

    expect(storageAttempts())->toBe(0);
});

it('uploads an audio file as an Audio Track of a Video, with its length', function (): void {
    $track = OpenApiSpec::answer('v1.videos.audio-track-uploads.finalize')[1];
    fakeLakeview([
        CreateUploadRequest::class => MockResponse::make(uploadSessionEnvelope([1, 2, 3], purpose: 'audio_track'), 201),
        FinalizeUploadRequest::class => MockResponse::make($track, 201),
    ]);
    $file = tempUploadFile('0123456789', '.mp3');

    $read = (new Lakeview('https://example.test/api/v1', 'tok', fakeStorage()))->multipartUpload()->audioTrack('vid-1', $file, 'audio/mpeg', 95);

    expect($read->id)->toBe($track['data']['id'])
        ->and(sentBody(CreateUploadRequest::class))->toBe(['file_name' => basename($file), 'file_size' => 10, 'content_type' => 'audio/mpeg'])
        ->and(sentBody(FinalizeUploadRequest::class))->toBe([
            'declared_duration_seconds' => 95,
            'parts' => [
                ['part_number' => 1, 'etag' => 'put-etag-1'],
                ['part_number' => 2, 'etag' => 'put-etag-2'],
                ['part_number' => 3, 'etag' => 'put-etag-3'],
            ],
        ]);
});
