<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Data;

/**
 * The server omits relationships unless the request sends `?include=`, so
 * `$subfolders` and `$videos` are empty on a plain GET and on every list.
 * `$parentId` is null for a top-level folder. `$videosCount` counts the videos
 * directly in the folder; the lists and `folders()->get()` fill it, and a folder
 * returned by a write leaves it null. Only `folders()->get()` fills `$subfoldersCount`.
 */
final readonly class FolderData
{
    use IndexesIncluded;
    use SerializesToArray;

    /**
     * @param  list<FolderData>  $subfolders
     * @param  list<VideoData>  $videos
     */
    public function __construct(
        public string $id,
        public string $name,
        public ?string $parentId,
        public string $createdAt,
        public string $updatedAt,
        public array $subfolders,
        public array $videos,
        public ?int $subfoldersCount,
        public ?int $videosCount,
        public string $teamId,
        public ?CreatedByData $createdBy,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $included
     * @param  array<string, mixed>  $meta  The top-level `meta` of the show response.
     */
    public static function fromJsonApi(array $data, array $included = [], array $meta = []): self
    {
        // A list puts each folder's count in the folder's own `meta`; a read puts it in the
        // response's top-level `meta`.
        $counts = new WireAttributes([...(array) ($data['meta'] ?? []), ...$meta]);

        $attrs = WireAttributes::ofResource($data);

        /** @var array<string, mixed> $relationships */
        $relationships = $data['relationships'] ?? [];

        // `included` can also hold the parent folder. Only the folders and videos
        // each relationship names are hydrated, so the parent never shows up as a subfolder.
        $includedIndex = self::indexIncluded($included);

        $subfolders = [];
        foreach (array_column((array) ($relationships['subfolders']['data'] ?? []), 'id') as $subfolderId) {
            if (isset($includedIndex['folders'][(string) $subfolderId])) {
                $subfolders[] = self::fromJsonApi($includedIndex['folders'][(string) $subfolderId]);
            }
        }

        $videos = [];
        foreach (array_column((array) ($relationships['videos']['data'] ?? []), 'id') as $videoId) {
            if (isset($includedIndex['videos'][(string) $videoId])) {
                $videos[] = VideoData::fromJsonApi($includedIndex['videos'][(string) $videoId]);
            }
        }

        return new self(
            id: $attrs->id(),
            name: $attrs->string('name'),
            parentId: $attrs->nullableString('parent_id'),
            createdAt: $attrs->string('created_at'),
            updatedAt: $attrs->string('updated_at'),
            subfolders: $subfolders,
            videos: $videos,
            subfoldersCount: $counts->nullableInt('subfolders_count'),
            videosCount: $counts->nullableInt('videos_count'),
            teamId: $attrs->string('team_id'),
            createdBy: $attrs->nullableInto('created_by', CreatedByData::fromArray(...)),
        );
    }
}
