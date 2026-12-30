<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Upload;

use Lakeview\Sdk\Data\UploadSessionData;
use Lakeview\Sdk\Data\VideoData;

/** A finished upload: the Upload Session the file went through and the Video it became. */
final readonly class UploadResult
{
    public function __construct(
        public UploadSessionData $session,
        public VideoData $video,
    ) {}
}
