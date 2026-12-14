<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Resources;

use Lakeview\Sdk\Concerns\SendsTypedRequests;
use Lakeview\Sdk\Data\LiveStreamData;
use Lakeview\Sdk\Exceptions\LakeviewRequestException;
use Lakeview\Sdk\Exceptions\MissingFieldException;
use Lakeview\Sdk\Requests\LiveStreams\LinkLiveStreamRecordingRequest;
use Lakeview\Sdk\Requests\LiveStreams\UpdateLiveStreamScheduledStartRequest;
use Lakeview\Sdk\Resources\Generated\LiveStreamsMethods;
use Saloon\Http\BaseResource;

/**
 * Every method throws {@see LakeviewRequestException} on a 4xx or 5xx response. Every
 * method that returns a value also throws {@see MissingFieldException} when the response
 * leaves out a field the API always sends; the request may have succeeded on the server.
 */
class LiveStreamsResource extends BaseResource
{
    use LiveStreamsMethods;
    use SendsTypedRequests;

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
}
