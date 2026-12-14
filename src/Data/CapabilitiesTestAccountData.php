<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Data;

use SensitiveParameter;

/**
 * `$expiresAt` is when the test account is deleted. `$claimUrl` is the link a person
 * opens to keep it; whoever has the link can claim the account. It is null when the
 * server does not send the link.
 */
final readonly class CapabilitiesTestAccountData
{
    use SerializesToArray;

    public function __construct(
        public string $expiresAt,
        #[SensitiveParameter] public ?string $claimUrl,
    ) {}

    /** @param  array<array-key, mixed>  $data */
    public static function fromArray(array $data): self
    {
        $attrs = new WireAttributes($data);

        return new self(
            expiresAt: $attrs->string('expires_at'),
            claimUrl: $attrs->nullableString('claim_url'),
        );
    }
}
