<?php

declare(strict_types=1);

namespace Lakeview\Sdk;

use Lakeview\Sdk\Resources\Resources;
use Lakeview\Sdk\Upload\MultipartUploader;
use SensitiveParameter;

/** The client: one method per resource of the API, generated from api.json, and the multipart upload. */
final readonly class Lakeview
{
    use Resources;

    public function __construct(
        private string $baseUrl,
        #[SensitiveParameter] private ?string $token = null,
    ) {}

    public function connector(): LakeviewConnector
    {
        return new LakeviewConnector($this->baseUrl, $this->token);
    }

    /** Uploads a file in parts: creates the Upload Session, sends each part to storage and finalizes. */
    public function multipartUpload(): MultipartUploader
    {
        return new MultipartUploader($this->uploads(), $this->audioTracks());
    }
}
