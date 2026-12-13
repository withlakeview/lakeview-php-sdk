<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Resources;

use Lakeview\Sdk\Concerns\SendsTypedRequests;
use Lakeview\Sdk\Data\LiveHostPreviewGrantData;
use Lakeview\Sdk\Data\LivePlaybackData;
use Lakeview\Sdk\Data\LiveStreamData;
use Lakeview\Sdk\Data\RestreamDestinationData;
use Lakeview\Sdk\Exceptions\LakeviewRequestException;
use Lakeview\Sdk\Exceptions\ListPagingException;
use Lakeview\Sdk\Exceptions\MissingFieldException;
use Lakeview\Sdk\Requests\LiveStreams\AddRestreamDestinationRequest;
use Lakeview\Sdk\Requests\LiveStreams\ChangeRestreamDestinationRequest;
use Lakeview\Sdk\Requests\LiveStreams\CreateHostPreviewGrantRequest;
use Lakeview\Sdk\Requests\LiveStreams\CreateLiveStreamRequest;
use Lakeview\Sdk\Requests\LiveStreams\CreateMeetingBridgeRequest;
use Lakeview\Sdk\Requests\LiveStreams\EndLiveStreamRequest;
use Lakeview\Sdk\Requests\LiveStreams\GetLivePlaybackRequest;
use Lakeview\Sdk\Requests\LiveStreams\GetLiveStreamRequest;
use Lakeview\Sdk\Requests\LiveStreams\GoLiveRequest;
use Lakeview\Sdk\Requests\LiveStreams\LinkLiveStreamRecordingRequest;
use Lakeview\Sdk\Requests\LiveStreams\ListLiveStreamsRequest;
use Lakeview\Sdk\Requests\LiveStreams\ListRestreamDestinationsRequest;
use Lakeview\Sdk\Requests\LiveStreams\MarkLiveStreamNoRecordingRequest;
use Lakeview\Sdk\Requests\LiveStreams\RemoveRestreamDestinationRequest;
use Lakeview\Sdk\Requests\LiveStreams\UpdateLiveStreamCustomFieldsRequest;
use Lakeview\Sdk\Requests\LiveStreams\UpdateLiveStreamScheduledStartRequest;
use Saloon\Http\BaseResource;
use SensitiveParameter;

/**
 * Every method throws {@see LakeviewRequestException} on a 4xx or 5xx response. Every
 * method that returns a value also throws {@see MissingFieldException} when the response
 * leaves out a field the API always sends; the request may have succeeded on the server.
 */
class LiveStreamsResource extends BaseResource
{
    use SendsTypedRequests;

    /**
     * Every Live Stream, newest first. The server pages this list, and the SDK asks for every page.
     *
     * A list that gets shorter between pages is read again. Adds and deletes
     * between the same two pages, or a reorder, can still hide or misorder an item.
     *
     * @return list<LiveStreamData>
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     * @throws ListPagingException When a page has no items before the last page, or the list keeps changing (retryable).
     */
    public function list(): array
    {
        return $this->sendForAllPages(fn (): ListLiveStreamsRequest => new ListLiveStreamsRequest);
    }

    public function get(string $liveStreamId): LiveStreamData
    {
        return $this->sendFor(new GetLiveStreamRequest($liveStreamId));
    }

    /**
     * Only this response carries the ingest credentials (`ingestServerUrl`,
     * `ingestStreamKey`); store them now. A reserve accepts only `normal` for `latency_tier`,
     * and refuses `source: studio`: Studio streams start from the Studio, which Lakeview runs
     * itself. Reads also return `realtime` for meeting and Studio streams.
     * `custom_fields` holds values by field key and must fit the field schema: `field_schema_id`,
     * or your Team's default schema without it. Send `custom_fields` whenever you send `field_schema_id`.
     *
     * The SDK makes an Idempotency-Key per call and resends it when it retries. Pass your own
     * `$idempotencyKey` when a retry can come from a new call (a queued job, a repeated press):
     * the same key within 24 hours returns the first reserve's response, not a second stream.
     * Use one stable key per reserve attempt; the same key with a different payload is refused.
     *
     * @param  array{title: string, dvr_mode?: bool, source?: 'encoder'|'studio', latency_tier?: 'normal'|'realtime', scheduled_start_at?: string|null, planned_minutes?: int|null, field_schema_id?: int|string, custom_fields?: array<string, mixed>}  $payload
     */
    public function reserve(array $payload, ?string $idempotencyKey = null): LiveStreamData
    {
        return $this->sendFor(new CreateLiveStreamRequest($payload, $idempotencyKey));
    }

    /**
     * `custom_fields` replaces every custom field value the Live Stream has. Send
     * `field_schema_id` to move it to another field schema; without it the Live Stream
     * keeps its schema. The server refuses values with a 422 when the Team has no field schema.
     *
     * @param  array{custom_fields: array<string, mixed>, field_schema_id?: int|string}  $payload
     */
    public function updateCustomFields(string $liveStreamId, array $payload): LiveStreamData
    {
        return $this->sendFor(new UpdateLiveStreamCustomFieldsRequest($liveStreamId, $payload));
    }

    /**
     * Sets when an encoder stream is planned to start, which the watch page shows as a
     * countdown, or clears it with null. The time must be in the future. It is a promise to
     * viewers, not a trigger: the stream still goes live on `goLive()`. Only an encoder
     * stream that is not live yet can change it; the server refuses any other with a 422.
     *
     * `$plannedMinutes` sets how long the stream is planned to run; the booking holds room on a
     * live server for that long, and the server checks that room again. Leave it null to keep
     * the current length. It can't exceed the longest recording the plan keeps.
     */
    public function updateScheduledStart(string $liveStreamId, ?string $scheduledStartAt, ?int $plannedMinutes = null): LiveStreamData
    {
        $payload = ['scheduled_start_at' => $scheduledStartAt];

        if ($plannedMinutes !== null) {
            $payload['planned_minutes'] = $plannedMinutes;
        }

        return $this->sendFor(new UpdateLiveStreamScheduledStartRequest($liveStreamId, $payload));
    }

    /**
     * Makes an uploaded Video the recording of an ended stream without DVR, such as a Studio
     * stream, so the stream's live viewing counts under that Video. A stream keeps the
     * first recording it was given, and sending the same Video again changes nothing. The
     * server refuses a stream that has not ended with a 409.
     */
    public function linkRecording(string $liveStreamId, string $videoId): LiveStreamData
    {
        return $this->sendFor(new LinkLiveStreamRecordingRequest($liveStreamId, ['video_id' => $videoId]));
    }

    /**
     * Says an ended stream without DVR, such as a Studio stream, gets no recording, so
     * Lakeview's library shows No recording at once instead of waiting for one. Saying it again
     * changes nothing, and a recording linked later still counts. The server refuses a stream
     * that has not ended with a 409.
     */
    public function markNoRecording(string $liveStreamId): LiveStreamData
    {
        return $this->sendFor(new MarkLiveStreamNoRecordingRequest($liveStreamId));
    }

    public function goLive(string $liveStreamId): LiveStreamData
    {
        return $this->sendFor(new GoLiveRequest($liveStreamId));
    }

    public function end(string $liveStreamId): LiveStreamData
    {
        return $this->sendFor(new EndLiveStreamRequest($liveStreamId));
    }

    /**
     * `restream_from` is the id of an earlier live stream of yours. Its restream destinations
     * are copied to the new stream, stream keys included, so an event you move to a new time
     * keeps pushing to the same places.
     *
     * `screen_share` says where the participants' video goes while someone shares their screen:
     * `overlap`, `beside` (the default) or `hide`. To change it before the meeting, cancel and
     * book again.
     *
     * `in_english`: true gives the meeting a live transcript; false skips it, and
     * captions are made from the recording afterwards.
     *
     * `custom_fields` and `field_schema_id` work as they do on `reserve()`.
     *
     * @param  array{title: string, meeting_url: string, layout: string, start: string, in_english: bool, scheduled_start_at?: string|null, planned_minutes?: int|null, restream_from?: string|null, screen_share?: 'overlap'|'beside'|'hide'|null, field_schema_id?: int|string, custom_fields?: array<string, mixed>}  $payload
     */
    public function meeting(array $payload): LiveStreamData
    {
        return $this->sendFor(new CreateMeetingBridgeRequest($payload));
    }

    /**
     * Pass `$hlsCopy` as true for a viewer whose browser plays HLS only through its own
     * player, with neither Media Source Extensions nor Managed Media Source, like Safari on
     * an iPhone before iOS 17.1. That player stops for good on a realtime stream's LL-HLS,
     * so `masterUrl` is then the stream's normal-latency HLS, with `whepUrl` null, while the
     * stream has one. A `normal` stream answers the same either way.
     */
    public function playback(string $liveStreamId, bool $hlsCopy = false): LivePlaybackData
    {
        return $this->sendFor(new GetLivePlaybackRequest($liveStreamId, $hlsCopy));
    }

    /** A single-use, 120-second grant for the host's own preview; get a new one for each swap. */
    public function hostPreviewGrant(string $liveStreamId): LiveHostPreviewGrantData
    {
        return $this->sendFor(new CreateHostPreviewGrantRequest($liveStreamId));
    }

    /** @return list<RestreamDestinationData> */
    public function restreamDestinations(string $liveStreamId): array
    {
        return $this->sendFor(new ListRestreamDestinationsRequest($liveStreamId));
    }

    /**
     * Up to 5 per live stream. A change takes effect the next time the feed connects.
     *
     * @param  array{label: string, platform: string, url: string, stream_key: string}  $payload
     */
    public function addRestreamDestination(string $liveStreamId, #[SensitiveParameter] array $payload): RestreamDestinationData
    {
        return $this->sendFor(new AddRestreamDestinationRequest($liveStreamId, $payload));
    }

    /**
     * Send only the fields that change; a `stream_key` replaces the old key.
     *
     * @param  array{label?: string, url?: string, stream_key?: string}  $payload
     */
    public function changeRestreamDestination(string $liveStreamId, string $restreamDestinationId, #[SensitiveParameter] array $payload): RestreamDestinationData
    {
        return $this->sendFor(new ChangeRestreamDestinationRequest($liveStreamId, $restreamDestinationId, $payload));
    }

    public function removeRestreamDestination(string $liveStreamId, string $restreamDestinationId): void
    {
        $this->sendForNoContent(new RemoveRestreamDestinationRequest($liveStreamId, $restreamDestinationId));
    }
}
