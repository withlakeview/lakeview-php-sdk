<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Concerns;

use Saloon\Traits\Body\HasJsonBody;

/**
 * Sends the payload its constructor took as the JSON body. A folder or field schema id
 * given as an integer goes out as a string: every id in the API is a string, and a caller
 * may hold one of these as a number.
 *
 * @internal
 */
trait SendsPayload
{
    use HasJsonBody;

    private const array ID_KEYS = ['folder_id', 'parent_id', 'field_schema_id'];

    /** @var array<string, mixed> */
    private readonly array $payload;

    /** @return array<string, mixed> */
    protected function defaultBody(): array
    {
        $body = $this->payload;

        foreach (self::ID_KEYS as $key) {
            if (is_int($body[$key] ?? null)) {
                $body[$key] = (string) $body[$key];
            }
        }

        return $body;
    }
}
