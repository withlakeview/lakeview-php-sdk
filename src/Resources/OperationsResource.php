<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Resources;

use Lakeview\Sdk\Concerns\SendsTypedRequests;
use Lakeview\Sdk\Data\OperationData;
use Lakeview\Sdk\Exceptions\LakeviewRequestException;
use Lakeview\Sdk\Exceptions\MissingFieldException;
use Lakeview\Sdk\Exceptions\OperationFailedException;
use Lakeview\Sdk\Exceptions\OperationTimedOutException;
use Lakeview\Sdk\Operations\Operation;
use Lakeview\Sdk\Resources\Generated\OperationsMethods;
use Saloon\Http\BaseResource;

class OperationsResource extends BaseResource
{
    use OperationsMethods;
    use SendsTypedRequests;

    /**
     * A handle to follow the Operation, built without sending a request: its `latest()` is
     * null until `refresh()` or `wait()` asks the server. Both throw
     * {@see LakeviewRequestException} on a 4xx or 5xx response.
     */
    public function track(string $operationId): Operation
    {
        return new Operation($this->connector, $operationId);
    }

    /**
     * @throws OperationFailedException When the Operation ends `failed` or `cancelled`.
     * @throws OperationTimedOutException When it is still queued or running after the default number of polls.
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     */
    public function wait(string $operationId): OperationData
    {
        return $this->track($operationId)->wait();
    }
}
