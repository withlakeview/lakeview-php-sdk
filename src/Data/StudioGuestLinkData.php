<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Data;

use SensitiveParameter;

/**
 * The link a guest opens in a browser, with no account, to join a Studio event backstage.
 * An event has one link that works at a time. `$expiresAt` is a day after the event's
 * start, or a day after the link was made when that is later.
 */
final readonly class StudioGuestLinkData
{
    use SerializesToArray;

    public function __construct(
        public string $id,
        #[SensitiveParameter] public string $url,
        public ?string $expiresAt,
    ) {}

    /** @param  array<string, mixed>  $data */
    public static function fromJsonApi(array $data): self
    {
        $attrs = WireAttributes::ofResource($data);

        return new self(
            id: $attrs->id(),
            url: $attrs->string('url'),
            expiresAt: $attrs->nullableString('expires_at'),
        );
    }
}
