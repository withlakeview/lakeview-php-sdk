<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Concerns;

use Lakeview\Sdk\Data\VideoData;
use Lakeview\Sdk\Data\VideoPageData;
use Lakeview\Sdk\Data\WireAttributes;
use Lakeview\Sdk\Exceptions\LakeviewRequestException;
use Lakeview\Sdk\Exceptions\ListPagingException;
use Lakeview\Sdk\Exceptions\MissingFieldException;
use Lakeview\Sdk\Requests\Videos\ListVideosRequest;

/** @internal */
trait ListsVideos
{
    use SendsTypedRequests;

    /**
     * The server pages this list, newest first. This method asks for every page
     * and returns them as one list, like the other list methods.
     *
     * `$folderId` picks which videos come back:
     * - false (the default): every video.
     * - null: only the videos not in any folder.
     * - an id: only the videos directly inside that folder. FolderData's string id works as it is.
     *
     * `$tags` keeps only the videos that have every one of them; the server cleans each
     * tag the way it saves them, so 'Product Demo' finds 'product-demo'. Up to 20 tags.
     *
     * `$customFields` keeps only the videos whose custom fields hold these values, by field
     * key. Every field must match. A list of values is for a field that takes several;
     * true and false are for a yes or no field.
     * `$customFieldsMissing` keeps only the videos with no value for every one of these keys.
     * `$notMatchingFields` keeps only the videos with a value that does not match its field schema.
     *
     * A list that gets shorter between pages is read again. Adds and deletes
     * between the same two pages, or a reorder, can still hide or misorder an item.
     *
     * @param  list<string>  $tags
     * @param  array<string, string|int|float|bool|list<string>>  $customFields
     * @param  list<string>  $customFieldsMissing
     * @return list<VideoData>
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     * @throws ListPagingException When a page has no items before the last page, or the list keeps changing (retryable).
     */
    public function list(
        int|string|false|null $folderId = false,
        array $tags = [],
        array $customFields = [],
        array $customFieldsMissing = [],
        bool $notMatchingFields = false,
    ): array {
        return $this->sendForAllPages(
            fn (): ListVideosRequest => new ListVideosRequest(
                folderId: is_int($folderId) ? (string) $folderId : $folderId,
                tags: $tags,
                customFieldsMissing: $customFieldsMissing,
                notMatchingFields: $notMatchingFields,
                customFields: $customFields,
            ));
    }

    /**
     * One page of the video list, newest first, for a picker that shows a page at a time;
     * `list()` reads every page. `$folderId` works as in `list()`, and `$includeSubfolders`
     * adds the videos in every folder inside it. `$search` keeps the videos whose title
     * contains it, case ignored. `$readyOnly` keeps the ones that can play now. `$origin`
     * keeps the ones that came to exist one of these ways: `uploaded`, `imported` or `live`
     * (a webinar recording). `['uploaded', 'imported']` keeps every video that is not a
     * webinar recording.
     *
     * @param  string|list<string>|null  $origin
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends.
     */
    public function page(
        int $page = 1,
        int|string|false|null $folderId = false,
        ?string $search = null,
        bool $readyOnly = false,
        string|array|null $origin = null,
        bool $includeSubfolders = false,
    ): VideoPageData {
        $request = new ListVideosRequest(
            folderId: is_int($folderId) ? (string) $folderId : $folderId,
            // The server reads the subfolder filter only with a folder id.
            includeSubfolders: $includeSubfolders && $folderId !== false && $folderId !== null,
            search: $search,
            status: $readyOnly ? 'ready' : null,
            origin: array_values((array) $origin),
        );
        $request->query()->add('page', $page);

        $response = $this->connector->send($request)->throw();
        $meta = new WireAttributes((array) $response->json('meta'));

        return new VideoPageData(
            videos: $request->createDtoFromResponse($response),
            page: $page,
            lastPage: MissingFieldException::whileReading($response, fn (): int => $meta->int('last_page')),
            total: MissingFieldException::whileReading($response, fn (): int => $meta->int('total')),
            readyTotal: MissingFieldException::whileReading($response, fn (): int => $meta->int('ready_total')),
        );
    }
}
