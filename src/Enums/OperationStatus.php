<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Enums;

use Lakeview\Sdk\Data\OperationData;
use Lakeview\Sdk\Exceptions\UnexpectedOperationStatusException;

enum OperationStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    /**
     * The status of an Operation as the API gave it.
     *
     * @throws UnexpectedOperationStatusException When the API names a status this SDK does not know.
     */
    public static function of(OperationData $operation): self
    {
        return self::tryFrom($operation->status) ?? throw new UnexpectedOperationStatusException($operation->id, $operation->status);
    }

    public function isTerminal(): bool
    {
        return match ($this) {
            self::Succeeded, self::Failed, self::Cancelled => true,
            self::Queued, self::Running => false,
        };
    }
}
