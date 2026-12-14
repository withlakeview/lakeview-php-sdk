<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Operations;

use InvalidArgumentException;
use Lakeview\Sdk\Concerns\PacesOperationPolls;
use Lakeview\Sdk\Concerns\SendsTypedRequests;
use Lakeview\Sdk\Data\OperationData;
use Lakeview\Sdk\Enums\OperationStatus;
use Lakeview\Sdk\Exceptions\LakeviewRequestException;
use Lakeview\Sdk\Exceptions\MissingFieldException;
use Lakeview\Sdk\Exceptions\OperationFailedException;
use Lakeview\Sdk\Exceptions\OperationTimedOutException;
use Lakeview\Sdk\Requests\Operations\GetOperationRequest;
use Saloon\Http\Connector;

final class Operation
{
    use PacesOperationPolls;
    use SendsTypedRequests;

    private ?OperationData $latest = null;

    public function __construct(
        private readonly Connector $connector,
        public readonly string $id,
    ) {}

    public static function fromData(Connector $connector, OperationData $operation): self
    {
        $tracked = new self($connector, $operation->id);
        $tracked->latest = $operation;

        return $tracked;
    }

    public function latest(): ?OperationData
    {
        return $this->latest;
    }

    /**
     * @throws LakeviewRequestException
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     */
    public function refresh(): OperationData
    {
        return $this->latest = $this->sendFor(new GetOperationRequest($this->id));
    }

    /**
     * @param  positive-int  $maxPolls
     *
     * @throws InvalidArgumentException When `$maxPolls` is below 1.
     * @throws OperationFailedException When the Operation ends `failed` or `cancelled`.
     * @throws OperationTimedOutException When the Operation is still queued or running after `$maxPolls` polls.
     * @throws LakeviewRequestException
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     */
    public function wait(int $maxPolls = self::DEFAULT_MAX_POLLS): OperationData
    {
        $this->requireAPoll($maxPolls);

        if ($this->latest instanceof OperationData && OperationStatus::of($this->latest)->isTerminal()) {
            return $this->succeededOrThrow($this->latest);
        }

        return $this->pollUntilSucceeded($this->id, $maxPolls, $this->refresh(...));
    }
}
