<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Resources;

use InvalidArgumentException;
use Lakeview\Sdk\Concerns\SendsTypedRequests;
use Lakeview\Sdk\Data\AudioTrackData;
use Lakeview\Sdk\Exceptions\LakeviewRequestException;
use Lakeview\Sdk\Exceptions\MissingFieldException;
use Lakeview\Sdk\Requests\Videos\CreateAudioTrackUploadRequest;
use Lakeview\Sdk\Requests\Videos\FinalizeAudioTrackUploadRequest;
use Lakeview\Sdk\Resources\Generated\AudioTracksMethods;
use Lakeview\Sdk\Upload\MultipartUploader;
use Saloon\Http\BaseResource;
use Saloon\Http\Connector;

class AudioTracksResource extends BaseResource
{
    use AudioTracksMethods;
    use SendsTypedRequests;

    private readonly MultipartUploader $uploader;

    public function __construct(Connector $connector)
    {
        parent::__construct($connector);

        $this->uploader = new MultipartUploader;
    }

    /**
     * `$durationSeconds` is the audio file's length. Lakeview rejects the upload when it
     * is too far from the Video's own duration, so no encode is spent on the wrong file.
     *
     * @throws LakeviewRequestException When any `/api/v1` call returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     * @throws InvalidArgumentException When the file is missing or empty, or its extension is not aac, mp3 or wav.
     */
    public function upload(string $videoId, string $filePath, int $durationSeconds): AudioTrackData
    {
        $plan = $this->sendFor(new CreateAudioTrackUploadRequest($videoId, [
            'file_name' => basename($filePath),
            'file_size' => MultipartUploader::fileSize($filePath),
            'content_type' => $this->contentType($filePath),
        ]));

        return $this->sendFor(new FinalizeAudioTrackUploadRequest($videoId, $plan->session->id, [
            'declared_duration_seconds' => $durationSeconds,
            'parts' => $this->uploader->uploadParts($filePath, $plan),
        ]));
    }

    private function contentType(string $filePath): string
    {
        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

        return match ($extension) {
            'aac' => 'audio/aac',
            'mp3' => 'audio/mpeg',
            'wav' => 'audio/wav',
            default => throw new InvalidArgumentException(
                "Cannot upload '{$extension}' as an audio track: Lakeview accepts aac, mp3 and wav."
            ),
        };
    }
}
