<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Data;

/**
 * The answer to listing capabilities: the actions in `$data`, and in `$meta` what the
 * Team's Plan has and, for a test account's token, when the account is deleted.
 */
final readonly class CapabilitiesData
{
    use SerializesToArray;

    /** @param  list<CapabilityData>  $data */
    public function __construct(
        public array $data,
        public CapabilitiesMetaData $meta,
    ) {}

    /**
     * @param  array<array-key, mixed>  $data  The document's `data`.
     * @param  ?array<int, array<string, mixed>>  $included
     * @param  ?array<string, mixed>  $meta  The document's `meta`.
     */
    public static function fromDocument(array $data, ?array $included, ?array $meta): self
    {
        return new self(
            data: array_map(CapabilityData::fromJsonApi(...), array_values($data)),
            meta: CapabilitiesMetaData::fromArray($meta ?? []),
        );
    }
}
