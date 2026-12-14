<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Upload;

/** How far a multipart upload is, given to the progress callback after each part. */
final readonly class UploadProgress
{
    public function __construct(
        public int $bytesUploaded,
        public int $totalBytes,
        public int $partsCompleted,
        public int $totalParts,
    ) {}
}
