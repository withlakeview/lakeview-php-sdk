<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Concerns;

use Closure;
use InvalidArgumentException;
use Lakeview\Sdk\Data\OperationData;
use Lakeview\Sdk\Enums\OperationStatus;
use Lakeview\Sdk\Exceptions\OperationFailedException;
use Lakeview\Sdk\Exceptions\OperationTimedOutException;
use Lakeview\Sdk\Http\RetryDelay;

/**
 * Every blocking wait polls through this loop: the Operation handle and the
 * library export both use it. One loop keeps the sleep between polls and
 * the timeout the same.
 */
trait PacesOperationPolls
{
    use PausesWithJitter;

    /** Used when `poll_after_seconds` is missing, so we never poll without a pause. */
    private const int DEFAULT_POLL_AFTER_SECONDS = 2;

    /**
     * How many polls a wait makes before it gives up, so a server that never finishes
     * can't hold the caller forever. Callers can raise it per call.
     */
    private const int DEFAULT_MAX_POLLS = 600;

    /**
     * A wait that may not poll could only time out, so it is refused before anything is sent.
     *
     * @throws InvalidArgumentException
     */
    private function requireAPoll(int $maxPolls): void
    {
        if ($maxPolls < 1) {
            throw new InvalidArgumentException("maxPolls is {$maxPolls}: a wait needs at least 1 poll.");
        }
    }

    /**
     * @param  positive-int  $maxPolls
     * @param  Closure(): OperationData  $poll  Sends one poll.
     *
     * @throws OperationFailedException When the Operation ends `failed` or `cancelled`.
     * @throws OperationTimedOutException When the Operation is still queued or running after `$maxPolls` polls.
     */
    private function pollUntilSucceeded(string $operationId, int $maxPolls, Closure $poll): OperationData
    {
        $attempt = 0;
        do {
            $attempt++;
            $latest = $poll();

            if (OperationStatus::of($latest)->isTerminal()) {
                return $this->succeededOrThrow($latest);
            }

            // A sleep after the final poll would only delay the timeout.
            if ($attempt < $maxPolls) {
                $this->pause($this->pollWaitFor($latest) * 1000);
            }
        } while ($attempt < $maxPolls);

        throw new OperationTimedOutException($operationId, OperationStatus::of($latest), $maxPolls);
    }

    /** @throws OperationFailedException */
    private function succeededOrThrow(OperationData $operation): OperationData
    {
        if (OperationStatus::of($operation) === OperationStatus::Succeeded) {
            return $operation;
        }

        throw OperationFailedException::fromOperation($operation);
    }

    private function pollWaitFor(OperationData $operation): int
    {
        // An answer that leaves the wait out of the Operation gives it in its `meta`.
        $fromMeta = $operation->meta['poll_after_seconds'] ?? null;

        return RetryDelay::seconds($operation->pollAfterSeconds ?? (is_int($fromMeta) ? $fromMeta : self::DEFAULT_POLL_AFTER_SECONDS));
    }
}
