<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Resources;

use Lakeview\Sdk\Concerns\ListsVideos;
use Lakeview\Sdk\Concerns\ManagesCaptionsAndChapters;
use Lakeview\Sdk\Concerns\ManagesTranscripts;
use Lakeview\Sdk\Data\CostEnvelopeData;
use Lakeview\Sdk\Data\OperationData;
use Lakeview\Sdk\Data\TagData;
use Lakeview\Sdk\Data\VideoData;
use Lakeview\Sdk\Exceptions\LakeviewRequestException;
use Lakeview\Sdk\Exceptions\MissingFieldException;
use Lakeview\Sdk\Requests\Tags\UpdateTagRequest;
use Lakeview\Sdk\Requests\Videos\MoveVideoToFolderRequest;
use Lakeview\Sdk\Requests\Videos\PreviewReprocessVideoRequest;
use Lakeview\Sdk\Requests\Videos\PreviewRetryFailedVideoRequest;
use Lakeview\Sdk\Requests\Videos\ReplaceVideoSourceRequest;
use Lakeview\Sdk\Resources\Generated\VideosMethods;
use Saloon\Http\BaseResource;

class VideosResource extends BaseResource
{
    use ListsVideos;
    use ManagesCaptionsAndChapters;
    use ManagesTranscripts;
    use VideosMethods;

    /**
     * Renames the Tag across all Videos that use it. Lakeview returns the cleaned name.
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends.
     */
    public function renameTag(string $tagId, string $name): TagData
    {
        return $this->sendFor(new UpdateTagRequest($tagId, ['name' => $name]));
    }

    /**
     * Puts the video in folder `$folderId`. Null takes it out of any folder.
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     */
    public function moveToFolder(string $videoId, int|string|null $folderId): VideoData
    {
        return $this->sendFor(new MoveVideoToFolderRequest($videoId, ['folder_id' => $folderId === null ? null : (string) $folderId]));
    }

    /**
     * What `reprocess()` would cost, without starting anything. `verdict` says whether
     * the run may start.
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     */
    public function previewReprocess(string $videoId): CostEnvelopeData
    {
        return $this->sendFor(new PreviewReprocessVideoRequest($videoId));
    }

    /**
     * What `retryFailed()` would cost, without starting anything. `verdict` says whether
     * the run may start.
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     */
    public function previewRetryFailed(string $videoId): CostEnvelopeData
    {
        return $this->sendFor(new PreviewRetryFailedVideoRequest($videoId));
    }

    /**
     * Swaps in a new file for the Video. Upload the file's parts to an Upload Session first
     * (see `uploads()`), then name that session here with the ETag of every part, in part order.
     * The work runs in the background: wait for the returned Operation with `operations()->wait()`.
     *
     * @param  list<array{part_number: int, etag: string}>  $parts
     * @param  array<string, mixed>  $sourceMetadata  What you already know about the new file, e.g. `duration_seconds`. Leaving it out clears the Video's old values until Lakeview reads the file. It follows the rules given on {@see UploadsResource::start()}.
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     */
    public function replaceSource(string $videoId, string $uploadSessionId, array $parts, array $sourceMetadata = []): OperationData
    {
        return $this->sendFor(new ReplaceVideoSourceRequest($videoId, [
            'upload_session_id' => $uploadSessionId,
            'parts' => $parts,
            ...($sourceMetadata === [] ? [] : ['source_metadata' => $sourceMetadata]),
        ]));
    }
}
