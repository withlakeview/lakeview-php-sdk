<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\LimitStream;
use Lakeview\Sdk\Data\UploadPlan;
use Lakeview\Sdk\Data\UploadProgress;
use Lakeview\Sdk\Data\UploadResult;
use Lakeview\Sdk\Data\VideoData;
use Lakeview\Sdk\Facades\Lakeview;
use Lakeview\Sdk\Http\StoragePutException;
use Lakeview\Sdk\Requests\Uploads\CancelUploadSessionRequest;
use Lakeview\Sdk\Requests\Uploads\CreateUploadSessionRequest;
use Lakeview\Sdk\Requests\Uploads\FinalizeUploadSessionRequest;
use Lakeview\Sdk\Requests\Uploads\GetUploadSessionRequest;
use Lakeview\Sdk\Requests\Uploads\ResumeUploadSessionRequest;
use Lakeview\Sdk\Resources\UploadsResource;
use Lakeview\Sdk\Tests\Support\OpenApiSpec;
use Lakeview\Sdk\Upload\MultipartUploader;
use Saloon\Http\Faking\MockResponse;
use Saloon\Laravel\Facades\Saloon;

/**
 * @param  array<string, int>  $failuresByUrl
 */
function uploadsResource(array $failuresByUrl = [], ?int $failureStatus = 503): UploadsResource
{
    fakeStorage($failuresByUrl, $failureStatus);

    return new UploadsResource(fakeConnector());
}

/**
 * @return array<string, mixed>
 */
function finalizedVideoEnvelope(): array
{
    $body = OpenApiSpec::answer('v1.uploads.finalize')[1];
    $body['data']['id'] = 'vid-1';

    return $body;
}

it('runs the full multipart flow from a file path and returns the created Video', function (): void {
    Saloon::fake([
        CreateUploadSessionRequest::class => MockResponse::make(uploadPlanEnvelope([1, 2, 3]), 201),
        FinalizeUploadSessionRequest::class => MockResponse::make(finalizedVideoEnvelope(), 201),
    ]);

    $result = uploadsResource()->start(tempUploadFile());

    expect($result->isComplete())->toBeTrue()
        ->and(array_keys($result->toArray()))->toBe(['session', 'video'])
        ->and($result->video)->toBeInstanceOf(VideoData::class)
        ->and($result->video->id)->toBe('vid-1')
        ->and($result->session->id)->toBe('u-1');

    Saloon::assertSent(CreateUploadSessionRequest::class);
    Saloon::assertSent(FinalizeUploadSessionRequest::class);
});

it('derives the create payload (file_name, file_size, content_type) from the file path', function (string $ending, string $contentType): void {
    Saloon::fake([
        CreateUploadSessionRequest::class => MockResponse::make(uploadPlanEnvelope([1, 2, 3]), 201),
        FinalizeUploadSessionRequest::class => MockResponse::make(finalizedVideoEnvelope(), 201),
    ]);

    $file = tempUploadFile('0123456789', $ending);
    uploadsResource()->start($file);

    expect(OpenApiSpec::node(['components', 'schemas', 'VideoMimeType', 'enum']))->toContain($contentType);

    Saloon::assertSent(function ($request) use ($file, $contentType): bool {
        if (! $request instanceof CreateUploadSessionRequest) {
            return false;
        }

        $body = $request->body()->all();

        expect($body['file_name'])->toBe(basename($file))
            ->and($body['file_size'])->toBe(10)
            ->and($body['content_type'])->toBe($contentType);

        return true;
    });
})->with([
    'mp4' => ['.mp4', 'video/mp4'],
    'webm' => ['.webm', 'video/webm'],
    'mov' => ['.mov', 'video/quicktime'],
    'qt' => ['.qt', 'video/quicktime'],
    'mkv' => ['.mkv', 'video/x-matroska'],
    'ts' => ['.ts', 'video/mp2t'],
    'an upper-case ending' => ['.TS', 'video/mp2t'],
]);

it('throws when the content type cannot be derived and no override is given', function (): void {
    $resource = uploadsResource();

    $resource->start(tempUploadFile('0123456789', '.bin'));
})->throws(InvalidArgumentException::class);

it('splits the file into one PUT per part with the correct byte windows', function (): void {
    Saloon::fake([
        CreateUploadSessionRequest::class => MockResponse::make(uploadPlanEnvelope([1, 2, 3]), 201),
        FinalizeUploadSessionRequest::class => MockResponse::make(finalizedVideoEnvelope(), 201),
    ]);

    uploadsResource()->start(tempUploadFile('0123456789'));

    expect(storageCalls())->toHaveCount(3);

    // Full parts then the remainder: 4 / 4 / 2.
    expect(array_column(storageCalls(), 'contentLength'))->toBe([4, 4, 2]);

    expect(storageCalls()[0]['content'])->toBe('0123')
        ->and(storageCalls()[1]['content'])->toBe('4567')
        ->and(storageCalls()[2]['content'])->toBe('89');
});

it('reads part_size from the session rather than hardcoding it', function (): void {
    // part_size 7 over a 10-byte file → 2 parts of 7 / 3.
    Saloon::fake([
        CreateUploadSessionRequest::class => MockResponse::make(
            uploadPlanEnvelope([1, 2], partSize: 7, totalParts: 2),
            201,
        ),
        FinalizeUploadSessionRequest::class => MockResponse::make(finalizedVideoEnvelope(), 201),
    ]);

    uploadsResource()->start(tempUploadFile('0123456789'));

    expect(array_column(storageCalls(), 'contentLength'))->toBe([7, 3])
        ->and(storageCalls()[0]['content'])->toBe('0123456')
        ->and(storageCalls()[1]['content'])->toBe('789');
});

it('finalizes with an ascending, complete part manifest and the required source_metadata key', function (): void {
    Saloon::fake([
        CreateUploadSessionRequest::class => MockResponse::make(uploadPlanEnvelope([1, 2, 3]), 201),
        FinalizeUploadSessionRequest::class => MockResponse::make(finalizedVideoEnvelope(), 201),
    ]);

    uploadsResource()->start(tempUploadFile());

    Saloon::assertSent(function ($request): bool {
        if (! $request instanceof FinalizeUploadSessionRequest) {
            return false;
        }

        $body = $request->body()->all();

        expect(array_column($body['parts'], 'part_number'))->toBe([1, 2, 3])
            ->and($body['parts'][0]['etag'])->toBe('put-etag-1')
            ->and($body['parts'][1]['etag'])->toBe('put-etag-2')
            ->and($body['parts'][2]['etag'])->toBe('put-etag-3')
            ->and($body)->toHaveKey('source_metadata')
            ->and($body['source_metadata'])->toHaveKey('duration_seconds');

        return true;
    });
});

it('merges caller source_metadata and folder_id into the finalize body', function (): void {
    Saloon::fake([
        CreateUploadSessionRequest::class => MockResponse::make(uploadPlanEnvelope([1, 2, 3]), 201),
        FinalizeUploadSessionRequest::class => MockResponse::make(finalizedVideoEnvelope(), 201),
    ]);

    uploadsResource()->start(
        tempUploadFile(),
        sourceMetadata: ['duration_seconds' => 12, 'probe_metadata' => ['codec' => 'h264']],
        folderId: 99,
    );

    Saloon::assertSent(function ($request): bool {
        if (! $request instanceof FinalizeUploadSessionRequest) {
            return false;
        }

        $body = $request->body()->all();

        expect($body['source_metadata']['duration_seconds'])->toBe(12)
            ->and($body['source_metadata']['resolution_width'])->toBeNull()
            ->and($body['source_metadata']['probe_metadata'])->toBe(['codec' => 'h264'])
            ->and($body['folder_id'])->toBe('99');

        return true;
    });
});

it('resumes by uploading only the missing parts and finalizes the full manifest', function (): void {
    Saloon::fake([
        ResumeUploadSessionRequest::class => MockResponse::make(
            uploadPlanEnvelope(
                presignedPartNumbers: [3],
                completedParts: [
                    ['part_number' => 1, 'etag' => 'srv-etag-1'],
                    ['part_number' => 2, 'etag' => 'srv-etag-2'],
                ],
            ),
            200,
        ),
        FinalizeUploadSessionRequest::class => MockResponse::make(finalizedVideoEnvelope(), 201),
    ]);

    $result = uploadsResource()->resume('u-1', tempUploadFile());

    // Only the missing part 3 is PUT.
    expect(storageCalls())->toHaveCount(1)
        ->and(storageCalls()[0]['contentLength'])->toBe(2)
        ->and(storageCalls()[0]['content'])->toBe('89')
        ->and($result->isComplete())->toBeTrue();

    // The finalize call lists all three parts in order, with the ETags the server
    // sent for the parts already uploaded.
    Saloon::assertSent(function ($request): bool {
        if (! $request instanceof FinalizeUploadSessionRequest) {
            return false;
        }

        $parts = $request->body()->all()['parts'];

        expect($parts)->toBe([
            ['part_number' => 1, 'etag' => 'srv-etag-1'],
            ['part_number' => 2, 'etag' => 'srv-etag-2'],
            ['part_number' => 3, 'etag' => 'put-etag-1'],
        ]);

        return true;
    });
});

it('fires byte-level progress after each part, ending at the file size', function (): void {
    Saloon::fake([
        CreateUploadSessionRequest::class => MockResponse::make(uploadPlanEnvelope([1, 2, 3]), 201),
        FinalizeUploadSessionRequest::class => MockResponse::make(finalizedVideoEnvelope(), 201),
    ]);

    /** @var list<UploadProgress> $events */
    $events = [];

    uploadsResource()->start(
        tempUploadFile(),
        onProgress: function (UploadProgress $progress) use (&$events): void {
            $events[] = $progress;
        },
    );

    expect($events)->toHaveCount(3);

    expect(array_map(fn (UploadProgress $p): int => $p->bytesUploaded, $events))->toBe([4, 8, 10]);
    expect(array_map(fn (UploadProgress $p): int => $p->partsCompleted, $events))->toBe([1, 2, 3]);

    $last = $events[2];
    expect($last->bytesUploaded)->toBe($last->totalBytes)
        ->and($last->totalBytes)->toBe(10)
        ->and($last->totalParts)->toBe(3);
});

it('retries a transient part failure with backoff and ultimately completes', function (): void {
    Saloon::fake([
        CreateUploadSessionRequest::class => MockResponse::make(uploadPlanEnvelope([1, 2, 3]), 201),
        FinalizeUploadSessionRequest::class => MockResponse::make(finalizedVideoEnvelope(), 201),
    ]);

    // Part 2 fails twice, succeeds on the 3rd attempt.
    $result = uploadsResource(['https://storage.test/uploads/u-1/parts/2' => 2])->start(tempUploadFile());

    expect($result->isComplete())->toBeTrue()
        ->and(storageCalls())->toHaveCount(3)
        // 1 (part 1) + 3 (part 2, two failures + success) + 1 (part 3) = 5 attempts.
        ->and(storageAttempts())->toBe(5);
});

it('surfaces the failure when a part exhausts all retry attempts and never finalizes', function (): void {
    Saloon::fake([
        CreateUploadSessionRequest::class => MockResponse::make(uploadPlanEnvelope([1, 2, 3]), 201),
        FinalizeUploadSessionRequest::class => MockResponse::make(finalizedVideoEnvelope(), 201),
    ]);

    // Part 1 always fails.
    $resource = uploadsResource(['https://storage.test/uploads/u-1/parts/1' => 99]);

    expect(fn (): UploadResult => $resource->start(tempUploadFile()))
        ->toThrow(RuntimeException::class);

    expect(storageAttempts())->toBe(3)
        ->and(storageCalls())->toBeEmpty();

    Saloon::assertNotSent(FinalizeUploadSessionRequest::class);
});

it('streams each part as a windowed LimitStream sized to the part, not the whole file', function (): void {
    Saloon::fake([
        CreateUploadSessionRequest::class => MockResponse::make(uploadPlanEnvelope([1, 2, 3]), 201),
        FinalizeUploadSessionRequest::class => MockResponse::make(finalizedVideoEnvelope(), 201),
    ]);

    uploadsResource()->start(tempUploadFile());

    foreach (storageCalls() as $call) {
        expect($call['streamClass'])->toBe(LimitStream::class)
            ->and($call['streamSize'])->toBe($call['contentLength']);
    }

    // The largest stream handed over is one part (4 bytes), never the 10-byte file.
    expect(max(array_column(storageCalls(), 'streamSize')))->toBe(4);
});

it('pauses after the current part when the progress callback returns false, without finalizing', function (): void {
    Saloon::fake([
        CreateUploadSessionRequest::class => MockResponse::make(uploadPlanEnvelope([1, 2, 3]), 201),
        FinalizeUploadSessionRequest::class => MockResponse::make(finalizedVideoEnvelope(), 201),
    ]);

    $result = uploadsResource()->start(
        tempUploadFile(),
        // Returns false after the first part, which pauses the upload.
        onProgress: static fn (UploadProgress $progress): false => false,
    );

    expect($result->isComplete())->toBeFalse()
        ->and($result->video)->toBeNull()
        // Only the first part was PUT before the pause.
        ->and(storageCalls())->toHaveCount(1);

    Saloon::assertNotSent(FinalizeUploadSessionRequest::class);
});

it('completes a previously paused upload via resume', function (): void {
    // Server has parts 1, 2 stored after the pause; part 3 remains.
    Saloon::fake([
        ResumeUploadSessionRequest::class => MockResponse::make(
            uploadPlanEnvelope(
                presignedPartNumbers: [3],
                completedParts: [
                    ['part_number' => 1, 'etag' => 'srv-etag-1'],
                    ['part_number' => 2, 'etag' => 'srv-etag-2'],
                ],
            ),
            200,
        ),
        FinalizeUploadSessionRequest::class => MockResponse::make(finalizedVideoEnvelope(), 201),
    ]);

    $result = uploadsResource()->resume('u-1', tempUploadFile());

    expect($result->isComplete())->toBeTrue()
        ->and($result->video->id)->toBe('vid-1')
        ->and(storageCalls())->toHaveCount(1);
});

it('cancels a session and returns the cancelled UploadSessionData', function (): void {
    Saloon::fake([
        CancelUploadSessionRequest::class => MockResponse::make(
            ['data' => uploadSessionResource(['status' => 'cancelled'])],
            200,
        ),
    ]);

    $session = uploadsResource()->cancel('u-1');

    expect($session->id)->toBe('u-1')
        ->and($session->status)->toBe('cancelled');

    Saloon::assertSent(CancelUploadSessionRequest::class);
});

it('gets a session and returns the flat UploadSessionData', function (): void {
    Saloon::fake([
        GetUploadSessionRequest::class => MockResponse::make(['data' => uploadSessionResource()], 200),
    ]);

    $session = uploadsResource()->get('u-1');

    expect($session->id)->toBe('u-1')
        ->and($session->fileName)->toBe('clip.mp4')
        ->and($session->partSize)->toBe(4)
        ->and($session->totalParts)->toBe(3);

    Saloon::assertSent(GetUploadSessionRequest::class);
});

it('retries a transport fault (null HTTP status) and ultimately completes', function (): void {
    Saloon::fake([
        CreateUploadSessionRequest::class => MockResponse::make(uploadPlanEnvelope([1, 2, 3]), 201),
        FinalizeUploadSessionRequest::class => MockResponse::make(finalizedVideoEnvelope(), 201),
    ]);

    // Part 2 suffers two connection-level faults (no status) then succeeds.
    $result = uploadsResource(
        ['https://storage.test/uploads/u-1/parts/2' => 2],
        failureStatus: null,
    )->start(tempUploadFile());

    expect($result->isComplete())->toBeTrue()
        ->and(storageAttempts())->toBe(5);
});

it('fails fast on a non-retryable 4xx without exhausting the retry attempts', function (): void {
    Saloon::fake([
        CreateUploadSessionRequest::class => MockResponse::make(uploadPlanEnvelope([1, 2, 3]), 201),
        FinalizeUploadSessionRequest::class => MockResponse::make(finalizedVideoEnvelope(), 201),
    ]);

    // An expired presigned URL gives a permanent 403: one attempt, then give up.
    $resource = uploadsResource(
        ['https://storage.test/uploads/u-1/parts/1' => 99],
        failureStatus: 403,
    );

    expect(fn (): UploadResult => $resource->start(tempUploadFile()))
        ->toThrow(StoragePutException::class);

    expect(storageAttempts())->toBe(1)
        ->and(storageCalls())->toBeEmpty();

    Saloon::assertNotSent(FinalizeUploadSessionRequest::class);
});

it('doubles the backoff between part retries', function (): void {
    fakeStorage(['https://storage.test/uploads/u-1/parts/1' => 2]);

    $plan = UploadPlan::fromJsonApi(uploadSessionResource(), null, [
        'presigned_urls' => [['part_number' => 1, 'url' => 'https://storage.test/uploads/u-1/parts/1']],
        'completed_parts' => [],
    ]);

    (new MultipartUploader)->uploadParts(tempUploadFile(), $plan);

    expect($this->pauses())->toBe([100, 200]);
});

it('refuses a file that is not the size its session was started for, before any part goes up', function (): void {
    fakeStorage();

    $plan = UploadPlan::fromJsonApi(uploadSessionResource(), null, [
        'presigned_urls' => [['part_number' => 1, 'url' => 'https://storage.test/uploads/u-1/parts/1']],
        'completed_parts' => [],
    ]);

    expect(fn (): ?array => (new MultipartUploader)->uploadParts(tempUploadFile('0123'), $plan))
        ->toThrow(InvalidArgumentException::class, 'is 4 bytes, but its Upload Session was started for 10');

    expect(storageAttempts())->toBe(0);
});

it('refuses a file that went missing after the session started', function (): void {
    fakeStorage();

    $plan = UploadPlan::fromJsonApi(uploadSessionResource(), null, ['presigned_urls' => [], 'completed_parts' => []]);

    expect(fn (): ?array => @(new MultipartUploader)->uploadParts('/nonexistent/clip.mp4', $plan))
        ->toThrow(InvalidArgumentException::class, 'missing, unreadable, or empty');
});

it('throws when starting an upload for an empty file', function (): void {
    expect(fn (): UploadResult => uploadsResource()->start(tempUploadFile('')))
        ->toThrow(InvalidArgumentException::class);
});

it('uses an explicit contentType override instead of guessing from the extension', function (): void {
    Saloon::fake([
        CreateUploadSessionRequest::class => MockResponse::make(uploadPlanEnvelope([1, 2, 3]), 201),
        FinalizeUploadSessionRequest::class => MockResponse::make(finalizedVideoEnvelope(), 201),
    ]);

    // No content type can be guessed from `.bin`. The override supplies one, so create still succeeds.
    uploadsResource()->start(
        tempUploadFile('0123456789', '.bin'),
        contentType: 'video/mp4',
    );

    Saloon::assertSent(function ($request): bool {
        if (! $request instanceof CreateUploadSessionRequest) {
            return false;
        }

        expect($request->body()->all()['content_type'])->toBe('video/mp4');

        return true;
    });
});

it('reports resume progress that includes the already-stored bytes', function (): void {
    Saloon::fake([
        ResumeUploadSessionRequest::class => MockResponse::make(
            uploadPlanEnvelope(
                presignedPartNumbers: [3],
                completedParts: [
                    ['part_number' => 1, 'etag' => 'srv-etag-1'],
                    ['part_number' => 2, 'etag' => 'srv-etag-2'],
                ],
            ),
            200,
        ),
        FinalizeUploadSessionRequest::class => MockResponse::make(finalizedVideoEnvelope(), 201),
    ]);

    /** @var list<UploadProgress> $events */
    $events = [];

    uploadsResource()->resume(
        'u-1',
        tempUploadFile(),
        onProgress: function (UploadProgress $progress) use (&$events): void {
            $events[] = $progress;
        },
    );

    // One event, for part 3, but the byte count already credits parts 1 and 2.
    expect($events)->toHaveCount(1);

    $event = $events[0];
    expect($event->bytesUploaded)->toBe(10)
        ->and($event->totalBytes)->toBe(10)
        ->and($event->partsCompleted)->toBe(3)
        ->and($event->totalParts)->toBe(3);
});

it('pauses during resume after the current part, without finalizing', function (): void {
    Saloon::fake([
        ResumeUploadSessionRequest::class => MockResponse::make(
            uploadPlanEnvelope(
                presignedPartNumbers: [2, 3],
                completedParts: [['part_number' => 1, 'etag' => 'srv-etag-1']],
            ),
            200,
        ),
        FinalizeUploadSessionRequest::class => MockResponse::make(finalizedVideoEnvelope(), 201),
    ]);

    $result = uploadsResource()->resume(
        'u-1',
        tempUploadFile(),
        onProgress: static fn (UploadProgress $progress): false => false,
    );

    expect($result->isComplete())->toBeFalse()
        ->and($result->video)->toBeNull()
        // Only the first missing part (part 2) was PUT before the pause.
        ->and(storageCalls())->toHaveCount(1);

    Saloon::assertNotSent(FinalizeUploadSessionRequest::class);
});

it('Lakeview::uploads() returns an UploadsResource that PUTs parts to storage', function (): void {
    config()->set('lakeview-sdk.base_url', 'https://example.test/api/v1');
    app()->forgetInstance(Lakeview::class);

    fakeStorage();

    Saloon::fake([
        CreateUploadSessionRequest::class => MockResponse::make(uploadPlanEnvelope([1, 2, 3]), 201),
        FinalizeUploadSessionRequest::class => MockResponse::make(finalizedVideoEnvelope(), 201),
    ]);

    $result = Lakeview::uploads()->start(tempUploadFile());

    expect($result->isComplete())->toBeTrue()
        ->and(storageCalls())->toHaveCount(3);

    Saloon::assertSent(CreateUploadSessionRequest::class);
    Saloon::assertSent(FinalizeUploadSessionRequest::class);
});
