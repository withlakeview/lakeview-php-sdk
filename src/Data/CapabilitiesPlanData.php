<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Data;

/**
 * Whether the Team's Plan has webinars (Live events) and the Studio.
 */
final readonly class CapabilitiesPlanData
{
    use SerializesToArray;

    public function __construct(
        public bool $webinars,
        public bool $studio,
    ) {}

    /** @param  array<array-key, mixed>  $data */
    public static function fromArray(array $data): self
    {
        $attrs = new WireAttributes($data);

        return new self(
            webinars: $attrs->bool('webinars'),
            studio: $attrs->bool('studio'),
        );
    }
}
