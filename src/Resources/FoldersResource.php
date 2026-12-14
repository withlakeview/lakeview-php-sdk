<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Resources;

use Lakeview\Sdk\Concerns\SendsTypedRequests;
use Lakeview\Sdk\Data\FolderData;
use Lakeview\Sdk\Exceptions\LakeviewRequestException;
use Lakeview\Sdk\Exceptions\ListPagingException;
use Lakeview\Sdk\Exceptions\MissingFieldException;
use Lakeview\Sdk\Requests\Folders\ListFoldersRequest;
use Lakeview\Sdk\Requests\Folders\MoveFolderRequest;
use Lakeview\Sdk\Resources\Generated\FoldersMethods;
use Saloon\Http\BaseResource;

class FoldersResource extends BaseResource
{
    use FoldersMethods;
    use SendsTypedRequests;

    /**
     * Every folder, at any depth. The server pages this list, 25 folders a page;
     * this method asks for every page and returns them as one list, like the other
     * list methods.
     *
     * A list that gets shorter between pages is read again. Adds and deletes
     * between the same two pages, or a reorder, can still hide or misorder an item.
     *
     * @return list<FolderData>
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     * @throws ListPagingException When a page has no items before the last page, or the list keeps changing (retryable).
     */
    public function list(): array
    {
        return $this->sendForAllPages(fn (): ListFoldersRequest => new ListFoldersRequest);
    }

    /**
     * Only the folders with no parent, every page as one list.
     *
     * A list that gets shorter between pages is read again. Adds and deletes
     * between the same two pages, or a reorder, can still hide or misorder an item.
     *
     * @return list<FolderData>
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     * @throws ListPagingException When a page has no items before the last page, or the list keeps changing (retryable).
     */
    public function topLevel(): array
    {
        return $this->sendForAllPages(fn (): ListFoldersRequest => new ListFoldersRequest(null));
    }

    /**
     * Only the folders directly inside folder `$parentId`, every page as one list.
     *
     * A list that gets shorter between pages is read again. Adds and deletes
     * between the same two pages, or a reorder, can still hide or misorder an item.
     *
     * @return list<FolderData>
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     * @throws ListPagingException When a page has no items before the last page, or the list keeps changing (retryable).
     */
    public function inside(int|string $parentId): array
    {
        return $this->sendForAllPages(fn (): ListFoldersRequest => new ListFoldersRequest((string) $parentId));
    }

    /**
     * Moves the folder, with everything in it, under `$parentId`. Null moves it to the top level.
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     */
    public function move(string $folderId, int|string|null $parentId): FolderData
    {
        return $this->sendFor(new MoveFolderRequest($folderId, ['parent_id' => $parentId === null ? null : (string) $parentId]));
    }
}
