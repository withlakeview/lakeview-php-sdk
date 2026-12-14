<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Upload;

use Lakeview\Sdk\Data\UploadSessionData;
use Lakeview\Sdk\Data\VideoData;

/** `$video` is null when the progress callback paused the upload; continue it with `resume()`. */
final readonly class UploadResult
{
    public function __construct(
        public UploadSessionData $session,
        public ?VideoData $video,
    ) {}
}
