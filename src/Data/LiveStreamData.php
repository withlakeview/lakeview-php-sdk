<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Data;

use SensitiveParameter;

/**
 * The stream key the encoder sends with is returned once, on the create response. It is null
 * on every later read.
 *
 * When a stream has ended and has no `$videoId` yet, `$recordingPending` says which case
 * it is: true means the recording is still being turned into a Video, false means none is coming.
 *
 * `$viewers` is how many people are watching now: the viewing sessions whose player signalled in
 * the last two minutes, so it trails a join or a leave by up to two minutes. The green room
 * monitor is not counted. It is null unless the stream is live.
 *
 * `$plannedMinutes` is how long the stream is planned to run from `$scheduledStartAt`; a
 * stream booked for later holds room on a live server for that long. It is null for a
 * stream with no scheduled start.
 */
final readonly class LiveStreamData
{
    use SerializesToArray;

    /**
     * @param  ?LiveBridgeData  $bridge  Null for an encoder stream.
     * @param  array<string>  $availableActions
     * @param  list<RestreamDestinationData>  $restreamDestinations
     * @param  array<string, mixed>  $customFields  Values by field key; the keys come from the field schema.
     * @param  list<string>  $notMatchingFields  Keys of the custom fields whose value does not match its field schema.
     */
    public function __construct(
        public string $id,
        public string $title,
        public string $status,
        public string $feederKind,
        public ?string $videoId,
        public string $watchUrl,
        public ?string $videoUrl,
        public bool $dvrMode,
        public bool $recordingPending,
        public string $latencyTier,
        public bool $feedConnected,
        public ?string $scheduledStartAt,
        public ?string $feedLastSeenAt,
        public ?string $reservedAt,
        public ?string $feedConnectedAt,
        public ?string $wentLiveAt,
        public ?string $endedAt,
        public ?string $archivedAt,
        public string $createdAt,
        public string $updatedAt,
        public ?LiveBridgeData $bridge,
        public ?string $ingestServerUrl,
        #[SensitiveParameter] public ?string $ingestStreamKey,
        public array $availableActions,
        public array $restreamDestinations,
        public string $teamId,
        public ?CreatedByData $createdBy,
        public array $customFields,
        public ?string $fieldSchemaId,
        public array $notMatchingFields,
        public ?int $viewers = null,
        public ?int $plannedMinutes = null,
    ) {}

    /** @param  array<string, mixed>  $data */
    public static function fromJsonApi(array $data): self
    {
        $attrs = WireAttributes::ofResource($data);

        $meta = new WireAttributes((array) ($data['meta'] ?? []));

        $ingest = $attrs->object('ingest');

        return new self(
            id: $attrs->id(),
            title: $attrs->string('title'),
            status: $attrs->string('status'),
            feederKind: $attrs->string('feeder_kind'),
            videoId: $attrs->nullableString('video_id'),
            watchUrl: $attrs->string('watch_url'),
            videoUrl: $attrs->nullableString('video_url'),
            dvrMode: $attrs->bool('dvr_mode'),
            recordingPending: $attrs->bool('recording_pending'),
            latencyTier: $attrs->string('latency_tier'),
            feedConnected: $attrs->bool('feed_connected'),
            scheduledStartAt: $attrs->nullableString('scheduled_start_at'),
            feedLastSeenAt: $attrs->nullableString('feed_last_seen_at'),
            reservedAt: $attrs->nullableString('reserved_at'),
            feedConnectedAt: $attrs->nullableString('feed_connected_at'),
            wentLiveAt: $attrs->nullableString('went_live_at'),
            endedAt: $attrs->nullableString('ended_at'),
            archivedAt: $attrs->nullableString('archived_at'),
            createdAt: $attrs->string('created_at'),
            updatedAt: $attrs->string('updated_at'),
            bridge: $attrs->nullableInto('bridge', LiveBridgeData::fromArray(...)),
            ingestServerUrl: $ingest->nullableString('server_url'),
            ingestStreamKey: $ingest->nullableString('stream_key'),
            availableActions: $meta->nullableArray('available_actions') ?? [],
            // The stream lists its destinations as flat objects that carry their `id`.
            restreamDestinations: array_map(
                fn (array $destination): RestreamDestinationData => RestreamDestinationData::fromJsonApi(['id' => $destination['id'] ?? null, 'attributes' => $destination]),
                array_values($attrs->array('restream_destinations')),
            ),
            teamId: $attrs->string('team_id'),
            createdBy: $attrs->nullableInto('created_by', CreatedByData::fromArray(...)),
            customFields: $attrs->array('custom_fields'),
            fieldSchemaId: $attrs->nullableString('field_schema_id'),
            notMatchingFields: $attrs->stringList('not_matching_fields'),
            viewers: $attrs->nullableInt('viewers'),
            plannedMinutes: $attrs->nullableInt('planned_minutes'),
        );
    }
}
