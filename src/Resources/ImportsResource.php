<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Resources;

use Lakeview\Sdk\Concerns\SendsTypedRequests;
use Lakeview\Sdk\Data\ImportData;
use Lakeview\Sdk\Exceptions\LakeviewRequestException;
use Lakeview\Sdk\Exceptions\MissingFieldException;
use Lakeview\Sdk\Requests\Imports\CreateImportRequest;
use Lakeview\Sdk\Resources\Generated\ImportsMethods;
use Saloon\Http\BaseResource;

class ImportsResource extends BaseResource
{
    use ImportsMethods;
    use SendsTypedRequests;

    /**
     * `$url` must be http or https. Poll the returned Import with {@see get()} until its
     * status is `succeeded`, `failed` or `cancelled`.
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     */
    public function createFromUrl(string $url): ImportData
    {
        return $this->sendFor(new CreateImportRequest(['url' => $url]));
    }
}
