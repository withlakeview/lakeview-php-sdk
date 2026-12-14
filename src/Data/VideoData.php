<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Data;

/**
 * The server omits relationships unless the request sends `?include=`, so
 * `$renditionIds`, `$assetIds`, `$latestProcessingJobId` and `$renditions` are
 * empty or null on a plain GET.
 */
final readonly class VideoData
{
    use IndexesIncluded;
    use SerializesToArray;

    /**
     * @param  array<string>  $renditionIds
     * @param  array<string>  $assetIds
     * @param  array<RenditionData>  $renditions
     * @param  array<string>  $availableActions
     * @param  list<string>  $tags
     * @param  array<string, mixed>|null  $processingStages
     * @param  array<string, mixed>  $customFields  Values by field key; the keys come from the field schema.
     * @param  list<string>  $notMatchingFields  Keys of the custom fields whose value does not match its field schema.
     */
    public function __construct(
        public string $id,
        public string $title,
        public ?string $description,
        public string $status,
        /** How the Video came to exist: `uploaded`, `imported` or `live`. */
        public string $origin,
        /** The Live Stream this Video is the recording of; null for any other Video. */
        public ?string $liveStreamId,
        public ?string $archivedAt,
        public ?string $archivedReason,
        public ?string $replacedAt,
        public ?string $orientation,
        public ?int $duration,
        public ?int $resolutionWidth,
        public ?int $resolutionHeight,
        public ?int $fileSize,
        public ?string $mimeType,
        public ?string $processingStatus,
        public ?array $processingStages,
        public string $createdAt,
        public string $updatedAt,
        public array $renditionIds,
        public array $assetIds,
        public ?string $latestProcessingJobId,
        public array $renditions,
        public array $availableActions,
        public ?string $folderId,
        public array $tags,
        public string $teamId,
        public ?CreatedByData $createdBy,
        public array $customFields,
        public ?string $fieldSchemaId,
        public array $notMatchingFields,
        /** A link to the Video's thumbnail image, or null until it has one. The link stops working an hour after it was made. */
        public ?string $thumbnailUrl = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $included
     */
    public static function fromJsonApi(array $data, array $included = []): self
    {
        $attrs = WireAttributes::ofResource($data);

        $relationships = new WireAttributes((array) ($data['relationships'] ?? []));
        $meta = new WireAttributes((array) ($data['meta'] ?? []));

        $renditionIds = array_column($relationships->object('renditions')->nullableArray('data') ?? [], 'id');
        $assetIds = array_column($relationships->object('assets')->nullableArray('data') ?? [], 'id');

        $latestJob = $relationships->object('latest_processing_job');
        $latestProcessingJobId = $latestJob->nullableArray('data') !== null ? $latestJob->object('data')->string('id') : null;

        return new self(
            id: $attrs->id(),
            title: $attrs->string('title'),
            description: $attrs->nullableString('description'),
            status: $attrs->string('status'),
            origin: $attrs->string('origin'),
            liveStreamId: $attrs->nullableString('live_stream_id'),
            archivedAt: $attrs->nullableString('archived_at'),
            archivedReason: $attrs->nullableString('archived_reason'),
            replacedAt: $attrs->nullableString('replaced_at'),
            orientation: $attrs->nullableString('orientation'),
            duration: $attrs->nullableInt('duration'),
            resolutionWidth: $attrs->nullableInt('resolution_width'),
            resolutionHeight: $attrs->nullableInt('resolution_height'),
            fileSize: $attrs->nullableInt('file_size'),
            mimeType: $attrs->nullableString('mime_type'),
            processingStatus: $attrs->nullableString('processing_status'),
            processingStages: $attrs->nullableArray('processing_stages'),
            createdAt: $attrs->string('created_at'),
            updatedAt: $attrs->string('updated_at'),
            renditionIds: $renditionIds,
            assetIds: $assetIds,
            latestProcessingJobId: $latestProcessingJobId,
            renditions: self::includedRenditions($renditionIds, $included),
            availableActions: $meta->nullableArray('available_actions') ?? [],
            folderId: $attrs->nullableString('folder_id'),
            tags: $attrs->stringList('tags'),
            teamId: $attrs->string('team_id'),
            createdBy: $attrs->nullableInto('created_by', CreatedByData::fromArray(...)),
            customFields: $attrs->array('custom_fields'),
            fieldSchemaId: $attrs->nullableString('field_schema_id'),
            notMatchingFields: $attrs->stringList('not_matching_fields'),
            thumbnailUrl: $attrs->nullableString('thumbnail_url'),
        );
    }

    /**
     * The renditions the relationship names that the response also carries in `included`.
     *
     * @param  array<mixed>  $renditionIds
     * @param  array<int, array<string, mixed>>  $included
     * @return array<RenditionData>
     */
    private static function includedRenditions(array $renditionIds, array $included): array
    {
        $includedIndex = self::indexIncluded($included);

        $renditions = [];
        foreach ($renditionIds as $renditionId) {
            if (isset($includedIndex['renditions'][$renditionId])) {
                $renditions[] = RenditionData::fromJsonApi($includedIndex['renditions'][$renditionId]);
            }
        }

        return $renditions;
    }
}
