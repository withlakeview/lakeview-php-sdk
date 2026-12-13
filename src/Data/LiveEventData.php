<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Data;

use SensitiveParameter;

/**
 * A webinar: one broadcast at a set time, with its own registration page. `$source` is
 * `encoder`, `meeting`, `studio` or `video`. `$state` runs `scheduled`, `connecting`,
 * `ready`, `live` (or `interrupted`), `ended` and `replay_ready`; `cancelled` and
 * `failed` are final too. `$pageUrl` is the registration page.
 *
 * `$ingestServerUrl` and `$ingestStreamKey` are set only on the answer to creating an
 * `encoder` event; store them then, because no read returns them.
 */
final readonly class LiveEventData
{
    use SerializesToArray;

    public function __construct(
        public string $id,
        public string $title,
        public string $source,
        public string $state,
        public string $scheduledStartAt,
        public string $timezone,
        public ?string $wentLiveAt,
        public ?string $endedAt,
        public ?string $pageUrl,
        public ?string $liveStreamId,
        public ?string $replayVideoId,
        public ?string $ingestServerUrl = null,
        #[SensitiveParameter] public ?string $ingestStreamKey = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $documentMeta
     */
    public static function fromJsonApi(array $data, array $documentMeta = []): self
    {
        $attrs = WireAttributes::ofResource($data);
        $ingest = new WireAttributes(new WireAttributes($documentMeta)->nullableArray('ingest') ?? []);

        return new self(
            id: $attrs->id(),
            title: $attrs->string('title'),
            source: $attrs->string('source'),
            state: $attrs->string('state'),
            scheduledStartAt: $attrs->string('scheduled_start_at'),
            timezone: $attrs->string('timezone'),
            wentLiveAt: $attrs->nullableString('went_live_at'),
            endedAt: $attrs->nullableString('ended_at'),
            pageUrl: $attrs->nullableString('page_url'),
            liveStreamId: $attrs->nullableString('live_stream_id'),
            replayVideoId: $attrs->nullableString('replay_video_id'),
            ingestServerUrl: $ingest->nullableString('server_url'),
            ingestStreamKey: $ingest->nullableString('stream_key'),
        );
    }
}
