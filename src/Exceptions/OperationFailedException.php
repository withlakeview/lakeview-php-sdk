<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Exceptions;

use Lakeview\Sdk\Data\OperationData;
use Lakeview\Sdk\Enums\OperationStatus;
use RuntimeException;

/**
 * Not a LakeviewRequestException: the server reports a failed or cancelled
 * Operation in a successful HTTP response, not in a 4xx or 5xx error.
 */
final class OperationFailedException extends RuntimeException
{
    public function __construct(
        public readonly string $operationId,
        public readonly string $operationType,
        public readonly OperationStatus $status,
        public readonly ?string $errorClass,
        public readonly ?string $errorReason,
    ) {
        $reason = $errorReason ?? 'no reason supplied';

        parent::__construct(
            "Operation {$operationId} ({$operationType}) ended as '{$status->value}': {$reason}"
        );
    }

    public static function fromOperation(OperationData $operation): self
    {
        return new self(
            operationId: $operation->id,
            operationType: $operation->type,
            status: OperationStatus::of($operation),
            errorClass: $operation->error?->class,
            errorReason: $operation->error?->reason,
        );
    }
}
