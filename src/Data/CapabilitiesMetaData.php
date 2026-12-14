<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Data;

/**
 * `$testAccount` is set only when the token belongs to a test account.
 */
final readonly class CapabilitiesMetaData
{
    use SerializesToArray;

    public function __construct(
        public CapabilitiesPlanData $plan,
        public ?CapabilitiesTestAccountData $testAccount,
    ) {}

    /** @param  array<array-key, mixed>  $data */
    public static function fromArray(array $data): self
    {
        $attrs = new WireAttributes($data);

        return new self(
            plan: CapabilitiesPlanData::fromArray($attrs->array('plan')),
            testAccount: $attrs->nullableInto('test_account', CapabilitiesTestAccountData::fromArray(...)),
        );
    }
}
