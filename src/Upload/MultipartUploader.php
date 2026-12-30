<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Upload;

use Closure;
use GuzzleHttp\Psr7\LimitStream;
use GuzzleHttp\Psr7\Utils;
use Lakeview\Sdk\Data\AudioTrackData;
use Lakeview\Sdk\Data\UploadSessionData;
use Lakeview\Sdk\Http\PresignedStorage;
use Lakeview\Sdk\LakeviewException;
use Lakeview\Sdk\Resources\AudioTracksResource;
use Lakeview\Sdk\Resources\UploadsResource;
use Saloon\Config;
use SensitiveParameter;

/**
 * Uploads a file in parts. The server picks the part size and hands out one presigned
 * URL per part still missing; each part is PUT to storage, and the ETags finalize the upload.
 */
final readonly class MultipartUploader
{
    /** A storage request is sent at most this many times: again after no answer, a 5xx, a 408 or a 429. */
    private const int STORAGE_TRIES = 3;

    /** Microseconds before the second try; the wait doubles after that. */
    private const int STORAGE_RETRY_WAIT = 100_000;

    public function __construct(
        private UploadsResource $uploads,
        private AudioTracksResource $audioTracks,
        private PresignedStorage $storage,
    ) {}

    /**
     * Uploads a file as a new Video. If a part or finalize fails, the exception gives the
     * Upload Session id in `uploadSessionId`. Check the session before you call `resume()`.
     *
     * @param  string  $contentType  The file's type, such as `video/mp4`, sent as it is. Lakeview refuses a type it does not take.
     * @param  ?Closure(UploadProgress): void  $onProgress  Called after each part.
     * @param  array<string, mixed>  $sourceMetadata  What you already know about the file, sent with the finalize call as `source_metadata`.
     *
     * @throws LakeviewException
     */
    public function start(string $filePath, string $contentType, ?Closure $onProgress = null, array $sourceMetadata = [], ?string $folderId = null): UploadResult
    {
        $session = $this->uploads->createSession([
            'file_name' => basename($filePath),
            'file_size' => $this->fileSize($filePath),
            'content_type' => $contentType,
        ]);

        try {
            return $this->finish($session, $filePath, $onProgress, $sourceMetadata, $folderId);
        } catch (LakeviewException $exception) {
            throw $exception->withUploadSessionId($session->id);
        }
    }

    /**
     * Uploads only the parts of an Upload Session the server is still missing.
     *
     * @param  ?Closure(UploadProgress): void  $onProgress  Called after each part.
     * @param  array<string, mixed>  $sourceMetadata
     *
     * @throws LakeviewException
     */
    public function resume(string $uploadSessionId, string $filePath, ?Closure $onProgress = null, array $sourceMetadata = [], ?string $folderId = null): UploadResult
    {
        return $this->finish($this->uploads->resumeSession($uploadSessionId), $filePath, $onProgress, $sourceMetadata, $folderId);
    }

    /**
     * Uploads a file as an extra Audio Track of a Video. `$durationSeconds` is the file's
     * length, which Lakeview checks against the Video's own.
     *
     * @param  string  $contentType  The file's type, such as `audio/mpeg`, sent as it is. Lakeview refuses a type it does not take.
     *
     * @throws LakeviewException
     */
    public function audioTrack(string $videoId, string $filePath, string $contentType, int $durationSeconds): AudioTrackData
    {
        $session = $this->audioTracks->createUpload($videoId, [
            'file_name' => basename($filePath),
            'file_size' => $this->fileSize($filePath),
            'content_type' => $contentType,
        ]);

        try {
            return $this->audioTracks->finalizeUpload($videoId, $session->id, [
                'declared_duration_seconds' => $durationSeconds,
                'parts' => $this->putParts($session, $filePath, null),
            ]);
        } catch (LakeviewException $exception) {
            throw $exception->withUploadSessionId($session->id);
        }
    }

    /**
     * @param  ?Closure(UploadProgress): void  $onProgress
     * @param  array<string, mixed>  $sourceMetadata
     */
    private function finish(UploadSessionData $session, string $filePath, ?Closure $onProgress, array $sourceMetadata, ?string $folderId): UploadResult
    {
        $payload = [
            'parts' => $this->putParts($session, $filePath, $onProgress),
            'source_metadata' => [...['duration_seconds' => null, 'resolution_width' => null, 'resolution_height' => null], ...$sourceMetadata],
            ...($folderId === null ? [] : ['folder_id' => $folderId]),
        ];

        return new UploadResult($session, $this->uploads->finalize($session->id, $payload));
    }

    /**
     * Sends each part the session still has a URL for, in the server's order. The parts the
     * server already has count toward progress and go into the returned list untouched.
     *
     * @param  ?Closure(UploadProgress): void  $onProgress
     * @return list<array{part_number: int, etag: string}>
     */
    private function putParts(UploadSessionData $session, string $filePath, ?Closure $onProgress): array
    {
        $fileSize = $this->fileSize($filePath);
        // A file of another size would be cut at the wrong offsets.
        if ($fileSize !== $session->fileSize) {
            throw LakeviewException::invalidArgument("'{$filePath}' is {$fileSize} bytes, but its Upload Session was started for {$session->fileSize}.");
        }
        $length = fn (int $partNumber): int => min($session->partSize, $fileSize - ($partNumber - 1) * $session->partSize);

        $parts = [];
        $bytesUploaded = 0;
        foreach ($session->completedParts ?? [] as $part) {
            $parts[] = ['part_number' => $part->partNumber, 'etag' => $part->etag];
            $bytesUploaded += $length($part->partNumber);
        }
        foreach ($session->presignedUrls ?? [] as $part) {
            $parts[] = ['part_number' => $part->partNumber, 'etag' => $this->put($part->url, $filePath, ($part->partNumber - 1) * $session->partSize, $length($part->partNumber))];
            $bytesUploaded += $length($part->partNumber);
            if ($onProgress instanceof Closure) {
                $onProgress(new UploadProgress($bytesUploaded, $fileSize, count($parts), $session->totalParts));
            }
        }
        usort($parts, static fn (array $a, array $b): int => $a['part_number'] <=> $b['part_number']);

        return $parts;
    }

    /** Opens a fresh stream for each try: a failed try may have read part of the body. */
    private function put(#[SensitiveParameter] string $url, string $filePath, int $offset, int $length): string
    {
        for ($try = 1; ; $try++) {
            try {
                return $this->storage->put($url, new LimitStream(Utils::streamFor(Utils::tryFopen($filePath, 'rb')), $length, $offset), $length);
            } catch (LakeviewException $exception) {
                if ($try === self::STORAGE_TRIES || ! $exception->retryable) {
                    throw $exception;
                }
                Config::sleep(self::STORAGE_RETRY_WAIT * 2 ** ($try - 1));
            }
        }
    }

    /** A session for a missing or empty file could never be finalized, so it is refused before one exists. */
    private function fileSize(string $filePath): int
    {
        $fileSize = @filesize($filePath);
        if ($fileSize === false || $fileSize === 0) {
            throw LakeviewException::invalidArgument("Cannot read '{$filePath}': the file is missing, unreadable, or empty.");
        }

        return $fileSize;
    }
}
