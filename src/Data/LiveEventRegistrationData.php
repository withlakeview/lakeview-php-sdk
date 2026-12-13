<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Data;

use SensitiveParameter;

/**
 * One person registered for a Live Event, with their attendance. The names and email are
 * null once the person's details are erased, after the event's registration retention
 * window. `$minutesWatched` is how long they were in the room while the event was live.
 *
 * `$joinUrl` is the person's own link into the room, and lets them in as this person.
 * Only the answer to adding the registration carries it; every read has null. Keep it
 * then if you send your own emails.
 */
final readonly class LiveEventRegistrationData
{
    use SerializesToArray;

    public function __construct(
        public string $id,
        public string $liveEventId,
        public ?string $firstName,
        public ?string $lastName,
        public ?string $email,
        public string $registeredAt,
        public bool $attended,
        public ?string $firstJoinedAt,
        public float $minutesWatched,
        #[SensitiveParameter] public ?string $joinUrl = null,
    ) {}

    /** @param  array<string, mixed>  $data */
    public static function fromJsonApi(array $data): self
    {
        $attrs = WireAttributes::ofResource($data);

        return new self(
            id: $attrs->id(),
            liveEventId: $attrs->string('live_event_id'),
            firstName: $attrs->nullableString('first_name'),
            lastName: $attrs->nullableString('last_name'),
            email: $attrs->nullableString('email'),
            registeredAt: $attrs->string('registered_at'),
            attended: $attrs->bool('attended'),
            firstJoinedAt: $attrs->nullableString('first_joined_at'),
            minutesWatched: $attrs->float('minutes_watched'),
            joinUrl: $attrs->nullableString('join_url'),
        );
    }
}
