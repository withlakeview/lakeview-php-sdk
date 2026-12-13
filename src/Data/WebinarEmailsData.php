<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Data;

/**
 * The registration confirmations and reminders sent in `$month` (YYYY-MM) against the
 * plan's monthly `$level`, null when the plan sets none. None are held back past it.
 */
final readonly class WebinarEmailsData
{
    use SerializesToArray;

    public function __construct(
        public string $month,
        public int $sent,
        public ?int $level,
    ) {}

    /** @param  array<array-key, mixed>  $data */
    public static function fromArray(array $data): self
    {
        $wire = new WireAttributes($data);

        return new self(
            month: $wire->string('month'),
            sent: $wire->int('sent'),
            level: $wire->nullableInt('level'),
        );
    }
}
