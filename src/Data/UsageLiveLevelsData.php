<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Data;

/**
 * The Live plan's levels. `$guestsOnStage` is how many guests can be on a Studio Stage at
 * once, and `$roomLevel` how many people can be in a webinar's room at once before
 * Lakeview gets in touch; nobody is turned away. Null means the plan sets none.
 */
final readonly class UsageLiveLevelsData
{
    use SerializesToArray;

    public function __construct(
        public ?int $guestsOnStage,
        public ?int $roomLevel,
        public WebinarEmailsData $webinarEmails,
    ) {}

    /** @param  array<array-key, mixed>  $data */
    public static function fromArray(array $data): self
    {
        $wire = new WireAttributes($data);

        return new self(
            guestsOnStage: $wire->nullableInt('guests_on_stage'),
            roomLevel: $wire->nullableInt('room_level'),
            webinarEmails: WebinarEmailsData::fromArray($wire->array('webinar_emails')),
        );
    }
}
