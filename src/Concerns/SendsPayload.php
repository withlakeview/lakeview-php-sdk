<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Concerns;

use Saloon\Traits\Body\HasJsonBody;

/**
 * Sends the payload its constructor took as the JSON body.
 *
 * @internal
 */
trait SendsPayload
{
    use HasJsonBody;

    /** @var array<string, mixed> */
    private readonly array $payload;

    /** @return array<string, mixed> */
    protected function defaultBody(): array
    {
        return $this->payload;
    }
}
