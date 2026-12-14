<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Concerns;

use Lakeview\Sdk\Data\TranscriptData;
use Lakeview\Sdk\Exceptions\LakeviewRequestException;
use Lakeview\Sdk\Exceptions\MissingFieldException;
use Lakeview\Sdk\Requests\Videos\UpdateVideoTranscriptRequest;

/** @internal */
trait ManagesTranscripts
{
    use SendsTypedRequests;

    /**
     * Send only the changed segments with the version they were read at. Lakeview
     * refuses corrections to a stale version and returns the new version on success.
     *
     * @param  list<array{id: string, text: string}>  $segments
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     */
    public function correctTranscript(string $videoId, int $version, array $segments): TranscriptData
    {
        return $this->sendFor(new UpdateVideoTranscriptRequest($videoId, ['version' => $version, 'segments' => $segments]));
    }
}
