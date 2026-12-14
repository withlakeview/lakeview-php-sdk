<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Resources;

use Closure;
use InvalidArgumentException;
use Lakeview\Sdk\Concerns\SendsTypedRequests;
use Lakeview\Sdk\Data\CostEnvelopeData;
use Lakeview\Sdk\Data\UploadPlan;
use Lakeview\Sdk\Data\UploadProgress;
use Lakeview\Sdk\Data\UploadResult;
use Lakeview\Sdk\Data\VideoData;
use Lakeview\Sdk\Exceptions\LakeviewRequestException;
use Lakeview\Sdk\Exceptions\MissingFieldException;
use Lakeview\Sdk\Requests\Uploads\CreateUploadSessionRequest;
use Lakeview\Sdk\Requests\Uploads\FinalizeUploadSessionRequest;
use Lakeview\Sdk\Requests\Uploads\PreviewUploadSessionRequest;
use Lakeview\Sdk\Requests\Uploads\ResumeUploadSessionRequest;
use Lakeview\Sdk\Resources\Generated\UploadsMethods;
use Lakeview\Sdk\Upload\MultipartUploader;
use Saloon\Http\BaseResource;
use Saloon\Http\Connector;

class UploadsResource extends BaseResource
{
    use SendsTypedRequests;
    use UploadsMethods;

    private readonly MultipartUploader $uploader;

    public function __construct(Connector $connector)
    {
        parent::__construct($connector);

        $this->uploader = new MultipartUploader;
    }

    /**
     * When `$onProgress` pauses the upload, the result has no Video and `isComplete()` is false.
     * Continue it later with {@see resume()}.
     *
     * @param  Closure|null  $onProgress  Called with an {@see UploadProgress} after each part; return false to pause.
     * @param  array<string, mixed>  $sourceMetadata  What you already know about the file, e.g. `duration_seconds`; sent with the finalize call as `source_metadata`. When it carries `probe_metadata.video`, that needs an integer `rotation` from 0 to 359 and a `color` object with `full_range`. Each `probe_metadata.audio_tracks` entry's `key` is a decimal string with no leading zero, at most 9 digits.
     *
     * @throws LakeviewRequestException When any `/api/v1` call returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     * @throws InvalidArgumentException When the file is missing, empty, or its content type cannot be
     *                                  derived and no `$contentType` override was given.
     */
    public function start(
        string $filePath,
        ?Closure $onProgress = null,
        array $sourceMetadata = [],
        int|string|null $folderId = null,
        ?string $contentType = null,
    ): UploadResult {
        $plan = $this->sendFor(
            new CreateUploadSessionRequest($this->createPayloadFor($filePath, $contentType)));

        return $this->runPlan($plan, $filePath, $onProgress, $sourceMetadata, $folderId);
    }

    /**
     * Asks the server whether this upload fits the quota and what it will cost, without creating anything.
     * The cost comes back in the same shape that `start()` and a quota denial return.
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     * @throws InvalidArgumentException When the file is missing, empty, or its content type
     *                                  cannot be derived and no `$contentType` override was given.
     */
    public function preview(string $filePath, ?string $contentType = null): CostEnvelopeData
    {
        return $this->sendFor(
            new PreviewUploadSessionRequest($this->createPayloadFor($filePath, $contentType)));
    }

    /**
     * Uploads only the parts the server is still missing.
     *
     * @param  Closure|null  $onProgress  Called with an {@see UploadProgress} after each part; return false to pause.
     * @param  array<string, mixed>  $sourceMetadata  Sent with the finalize call as `source_metadata`, under the rules given on {@see start()}.
     *
     * @throws LakeviewRequestException When any `/api/v1` call returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     */
    public function resume(
        string $uploadSessionId,
        string $filePath,
        ?Closure $onProgress = null,
        array $sourceMetadata = [],
        int|string|null $folderId = null,
    ): UploadResult {
        $plan = $this->sendFor(new ResumeUploadSessionRequest($uploadSessionId));

        return $this->runPlan($plan, $filePath, $onProgress, $sourceMetadata, $folderId);
    }

    /** @param  array<string, mixed>  $sourceMetadata */
    private function runPlan(
        UploadPlan $plan,
        string $filePath,
        ?Closure $onProgress,
        array $sourceMetadata,
        int|string|null $folderId,
    ): UploadResult {
        $parts = $this->uploader->uploadParts($filePath, $plan, $onProgress);

        if ($parts === null) {
            return new UploadResult(session: $plan->session, video: null);
        }

        $video = $this->finalize($plan->session->id, $parts, $sourceMetadata, $folderId);

        return new UploadResult(session: $plan->session, video: $video);
    }

    /**
     * @param  list<array{part_number: int, etag: string}>  $parts
     * @param  array<string, mixed>  $sourceMetadata
     */
    private function finalize(string $uploadSessionId, array $parts, array $sourceMetadata, int|string|null $folderId): VideoData
    {
        $payload = [
            'parts' => $parts,
            'source_metadata' => array_merge([
                'duration_seconds' => null,
                'resolution_width' => null,
                'resolution_height' => null,
            ], $sourceMetadata),
        ];

        if ($folderId !== null) {
            $payload['folder_id'] = (string) $folderId;
        }

        return $this->sendFor(new FinalizeUploadSessionRequest($uploadSessionId, $payload));
    }

    /**
     * `start()` and `preview()` both build their payload here, so a preview prices
     * exactly the upload that `start()` would create.
     *
     * @return array{file_name: string, file_size: int, content_type: string}
     */
    private function createPayloadFor(string $filePath, ?string $contentType): array
    {
        return [
            'file_name' => basename($filePath),
            'file_size' => MultipartUploader::fileSize($filePath),
            'content_type' => $contentType ?? $this->guessContentType($filePath),
        ];
    }

    /**
     * Knows only the video types the create endpoint accepts. For any other file
     * the caller passes `$contentType`.
     */
    private function guessContentType(string $filePath): string
    {
        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

        return match ($extension) {
            'mp4' => 'video/mp4',
            'webm' => 'video/webm',
            'mov', 'qt' => 'video/quicktime',
            'mkv' => 'video/x-matroska',
            'ts' => 'video/mp2t',
            default => throw new InvalidArgumentException(
                "Cannot determine content type for file extension '{$extension}'. Pass an explicit \$contentType to uploads()->start()."
            ),
        };
    }
}
