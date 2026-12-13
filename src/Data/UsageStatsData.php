<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Data;

/**
 * `liveStreaming` is the only entitlement flag the server declares. `live` holds the Live
 * plan's levels, and is null on a plan without webinars.
 */
final readonly class UsageStatsData
{
    use SerializesToArray;

    /**
     * @param  list<UsageMeterData>  $meters  One per Meter.
     */
    public function __construct(
        public string $id,
        public array $meters,
        public UsageBudgetData $budget,
        public bool $liveStreaming,
        public ?UsageLiveLevelsData $live = null,
    ) {}

    /** @param  array<string, mixed>  $data */
    public static function fromJsonApi(array $data): self
    {
        $attrs = WireAttributes::ofResource($data);

        $entitlements = $attrs->object('entitlements');

        return new self(
            id: $attrs->id(),
            meters: array_map(UsageMeterData::fromArray(...), array_values($attrs->array('meters'))),
            budget: UsageBudgetData::fromArray($attrs->array('budget')),
            liveStreaming: $entitlements->bool('live_streaming'),
            live: $attrs->nullableInto('live', UsageLiveLevelsData::fromArray(...)),
        );
    }
}
