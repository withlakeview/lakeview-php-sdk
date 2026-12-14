<?php

declare(strict_types=1);

use Lakeview\Sdk\Data\ApiTokenData;
use Lakeview\Sdk\Data\AssetData;
use Lakeview\Sdk\Data\AudioTrackData;
use Lakeview\Sdk\Data\CapabilitiesData;
use Lakeview\Sdk\Data\CapabilitiesMetaData;
use Lakeview\Sdk\Data\CapabilitiesPlanData;
use Lakeview\Sdk\Data\CapabilitiesTestAccountData;
use Lakeview\Sdk\Data\CapabilityData;
use Lakeview\Sdk\Data\CaptionData;
use Lakeview\Sdk\Data\CaptionTranslationData;
use Lakeview\Sdk\Data\ChapterData;
use Lakeview\Sdk\Data\ChaptersData;
use Lakeview\Sdk\Data\CostEnvelopeData;
use Lakeview\Sdk\Data\CostMeterData;
use Lakeview\Sdk\Data\CreatedByData;
use Lakeview\Sdk\Data\DailyRowData;
use Lakeview\Sdk\Data\DuplicateContentData;
use Lakeview\Sdk\Data\DuplicateVideoData;
use Lakeview\Sdk\Data\ExportManifestData;
use Lakeview\Sdk\Data\ExportObjectData;
use Lakeview\Sdk\Data\ExportVideoData;
use Lakeview\Sdk\Data\FieldSchemaData;
use Lakeview\Sdk\Data\FolderData;
use Lakeview\Sdk\Data\FolderShareLinkData;
use Lakeview\Sdk\Data\HlsLinkData;
use Lakeview\Sdk\Data\ImportData;
use Lakeview\Sdk\Data\ImportFailureData;
use Lakeview\Sdk\Data\LiveBridgeData;
use Lakeview\Sdk\Data\LiveEventData;
use Lakeview\Sdk\Data\LiveEventRegistrationData;
use Lakeview\Sdk\Data\LiveHostPreviewGrantData;
use Lakeview\Sdk\Data\LivePlaybackData;
use Lakeview\Sdk\Data\LiveRowData;
use Lakeview\Sdk\Data\LiveStreamData;
use Lakeview\Sdk\Data\LiveTranscriptConnectionData;
use Lakeview\Sdk\Data\LiveTranscriptData;
use Lakeview\Sdk\Data\LiveViewingTotalsData;
use Lakeview\Sdk\Data\OperationData;
use Lakeview\Sdk\Data\PlaybackAudioTrackData;
use Lakeview\Sdk\Data\PlaybackData;
use Lakeview\Sdk\Data\PublicLinkData;
use Lakeview\Sdk\Data\RenditionData;
use Lakeview\Sdk\Data\RestreamDestinationData;
use Lakeview\Sdk\Data\SchemaFieldData;
use Lakeview\Sdk\Data\ScreeningData;
use Lakeview\Sdk\Data\ScreeningPlaybackData;
use Lakeview\Sdk\Data\SearchResultData;
use Lakeview\Sdk\Data\StorageStatsData;
use Lakeview\Sdk\Data\StudioGuestLinkData;
use Lakeview\Sdk\Data\TagData;
use Lakeview\Sdk\Data\TeamEmbedOriginsData;
use Lakeview\Sdk\Data\TeamOverageBudgetData;
use Lakeview\Sdk\Data\TestAccountData;
use Lakeview\Sdk\Data\TranscriptData;
use Lakeview\Sdk\Data\TranscriptExportData;
use Lakeview\Sdk\Data\TranscriptSegmentData;
use Lakeview\Sdk\Data\UploadPlan;
use Lakeview\Sdk\Data\UploadProgress;
use Lakeview\Sdk\Data\UploadResult;
use Lakeview\Sdk\Data\UploadSessionData;
use Lakeview\Sdk\Data\UsageBudgetData;
use Lakeview\Sdk\Data\UsageLiveLevelsData;
use Lakeview\Sdk\Data\UsageMeterData;
use Lakeview\Sdk\Data\UsageStatsData;
use Lakeview\Sdk\Data\VideoData;
use Lakeview\Sdk\Data\VideoPageData;
use Lakeview\Sdk\Data\VideoTotalsData;
use Lakeview\Sdk\Data\ViewerRowData;
use Lakeview\Sdk\Data\ViewingTotalsData;
use Lakeview\Sdk\Data\WatchLinkData;
use Lakeview\Sdk\Data\WebhookDeadLetterData;
use Lakeview\Sdk\Data\WebhookDeliveryAttemptData;
use Lakeview\Sdk\Data\WebhookEndpointData;
use Lakeview\Sdk\Data\WebhookSecretData;
use Lakeview\Sdk\Data\WebinarEmailsData;
use Lakeview\Sdk\Data\WireAttributes;
use Lakeview\Sdk\Tests\Support\OpenApiSpec;
use PHPUnit\Framework\Assert;

/**
 * The DTOs are written by hand, and nothing else keeps their fields in step with
 * openapi/v1.json. So this file fails when the two disagree, either way:
 *   1. Every schema attribute needs a DTO constructor parameter, or the DTO
 *      quietly drops data the server sends.
 *   2. Every constructor parameter must match a spec attribute (camelCase or
 *      alias), the resource `id`, or an entry in DTO_DERIVED_PARAMETERS.
 *   3. A parameter is nullable when the spec types its attribute with `null`, and
 *      not nullable when the schema lists the attribute as `required` with no `null`.
 *      Most attribute schemas have no `required` list, so for those the spec cannot
 *      say whether a nullable parameter is right, and the check passes it.
 *
 * A DTO that spreads one sub-object over several parameters (e.g. `attributes.rollup`
 * onto rollupTotal/Landed/Failed/Skipped) aliases the sub-object to one parameter and
 * lists the rest in DTO_DERIVED_PARAMETERS.
 */

/**
 * `mode` 'jsonapi' reads fields from `properties.attributes.properties`; 'flat'
 * reads them from `properties`. `aliases` maps a spec field to the DTO parameter
 * that carries it when a plain camelCase match would miss it.
 *
 * @return array<string, array{dto: class-string, label: string, mode: string, path: list<string>, aliases: array<string, string>}>
 */
function dtoSchemaMappings(): array
{
    $componentsBase = ['components', 'schemas'];

    return [
        'VideoData' => [
            'dto' => VideoData::class,
            'label' => 'VideoResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'VideoResource'],
            'aliases' => [],
        ],
        'FolderData' => [
            'dto' => FolderData::class,
            'label' => 'FolderResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'FolderResource'],
            'aliases' => [],
        ],
        'OperationData' => [
            'dto' => OperationData::class,
            'label' => 'OperationResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'OperationResource'],
            // `progress` and `error` are sub-objects spread over scalar parameters.
            'aliases' => ['progress' => 'progressPercentage', 'error' => 'errorClass'],
        ],
        'UploadSessionData' => [
            'dto' => UploadSessionData::class,
            'label' => 'UploadSessionResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'UploadSessionResource'],
            'aliases' => [],
        ],
        'LiveStreamData' => [
            'dto' => LiveStreamData::class,
            // Checked against the plain resource. The `ingest` sub-object exists only on the
            // create response (LiveStreamCredentialResource); its fields are listed in
            // DTO_DERIVED_PARAMETERS below.
            'label' => 'LiveStreamResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'LiveStreamResource'],
            'aliases' => [],
        ],
        'LiveHostPreviewGrantData' => [
            'dto' => LiveHostPreviewGrantData::class,
            'label' => 'LiveHostPreviewGrantResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'LiveHostPreviewGrantResource'],
            'aliases' => [],
        ],
        'ScreeningData' => [
            'dto' => ScreeningData::class,
            'label' => 'ScreeningResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'ScreeningResource'],
            'aliases' => [],
        ],
        'ScreeningPlaybackData' => [
            'dto' => ScreeningPlaybackData::class,
            'label' => 'ScreeningPlaybackResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'ScreeningPlaybackResource'],
            'aliases' => [],
        ],
        'LivePlaybackData' => [
            'dto' => LivePlaybackData::class,
            'label' => 'LivePlaybackResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'LivePlaybackResource'],
            'aliases' => [],
        ],
        'PlaybackData' => [
            'dto' => PlaybackData::class,
            'label' => 'PlaybackResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'PlaybackResource'],
            'aliases' => [],
        ],
        'RenditionData' => [
            'dto' => RenditionData::class,
            'label' => 'RenditionResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'RenditionResource'],
            'aliases' => [],
        ],
        'AudioTrackData' => [
            'dto' => AudioTrackData::class,
            'label' => 'AudioTrackResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'AudioTrackResource'],
            'aliases' => [],
        ],
        'AssetData' => [
            'dto' => AssetData::class,
            'label' => 'AssetResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'AssetResource'],
            // The asset's own kind is `attributes.type`. It is renamed to `assetType`
            // so it does not clash with the JSON:API resource `type`.
            'aliases' => ['type' => 'assetType'],
        ],
        'ImportData' => [
            'dto' => ImportData::class,
            'label' => 'ImportOperationResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'ImportOperationResource'],
            // `rollup` is a sub-object spread over rollupTotal/Landed/Failed/Skipped.
            'aliases' => ['rollup' => 'rollupTotal'],
        ],
        'TestAccountData' => [
            'dto' => TestAccountData::class,
            'label' => 'TestAccountResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'TestAccountResource'],
        ],
        'ApiTokenData' => [
            'dto' => ApiTokenData::class,
            'label' => 'ApiTokenResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'ApiTokenResource'],
        ],
        'HlsLinkData' => [
            'dto' => HlsLinkData::class,
            'label' => 'HlsLinkResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'HlsLinkResource'],
            'aliases' => [],
        ],
        'WatchLinkData' => [
            'dto' => WatchLinkData::class,
            // The created-link schema has every field of the listed one, plus the one-time `url`.
            'label' => 'CreatedWatchLinkResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'CreatedWatchLinkResource'],
            'aliases' => [],
        ],
        'PublicLinkData' => [
            'dto' => PublicLinkData::class,
            'label' => 'PublicLinkResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'PublicLinkResource'],
            'aliases' => [],
        ],
        'FolderShareLinkData' => [
            'dto' => FolderShareLinkData::class,
            // The created-link schema has every field of the listed one, plus the one-time `url`.
            'label' => 'CreatedFolderShareLinkResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'CreatedFolderShareLinkResource'],
            'aliases' => [],
        ],
        'WebhookDeadLetterData' => [
            'dto' => WebhookDeadLetterData::class,
            'label' => 'WebhookDeadLetterResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'WebhookDeadLetterResource'],
            'aliases' => [],
        ],
        'WebhookDeliveryAttemptData' => [
            'dto' => WebhookDeliveryAttemptData::class,
            'label' => 'WebhookDeliveryAttemptResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'WebhookDeliveryAttemptResource'],
            'aliases' => [],
        ],
        'TeamOverageBudgetData' => [
            'dto' => TeamOverageBudgetData::class,
            'label' => 'TeamOverageBudgetResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'TeamOverageBudgetResource'],
            'aliases' => [],
        ],
        'TeamEmbedOriginsData' => [
            'dto' => TeamEmbedOriginsData::class,
            'label' => 'TeamEmbedOriginsResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'TeamEmbedOriginsResource'],
            'aliases' => [],
        ],
        'DuplicateContentData' => [
            'dto' => DuplicateContentData::class,
            'label' => 'DuplicateContentResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'DuplicateContentResource'],
            'aliases' => [],
        ],
        'CaptionTranslationData' => [
            'dto' => CaptionTranslationData::class,
            'label' => 'CaptionTranslationResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'CaptionTranslationResource'],
            'aliases' => [],
        ],
        'ImportFailureData' => [
            'dto' => ImportFailureData::class,
            'label' => 'ImportOperationResource.failures.items',
            'mode' => 'flat',
            'path' => [...$componentsBase, 'ImportOperationResource', 'properties', 'attributes', 'properties', 'failures', 'items'],
            'aliases' => [],
        ],
        'TranscriptData' => [
            'dto' => TranscriptData::class,
            'label' => 'TranscriptResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'TranscriptResource'],
            'aliases' => [],
        ],
        'TranscriptExportData' => [
            'dto' => TranscriptExportData::class,
            'label' => 'TranscriptExportResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'TranscriptExportResource'],
            'aliases' => [],
        ],
        'TranscriptSegmentData' => [
            'dto' => TranscriptSegmentData::class,
            'label' => 'TranscriptResource.segments.items',
            'mode' => 'flat',
            'path' => [...$componentsBase, 'TranscriptResource', 'properties', 'attributes', 'properties', 'segments', 'items'],
            'aliases' => [],
        ],
        'ChaptersData' => [
            'dto' => ChaptersData::class,
            'label' => 'ChaptersResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'ChaptersResource'],
            'aliases' => [],
        ],
        'ChapterData' => [
            'dto' => ChapterData::class,
            'label' => 'ChaptersResource.chapters.items',
            'mode' => 'flat',
            'path' => [...$componentsBase, 'ChaptersResource', 'properties', 'attributes', 'properties', 'chapters', 'items'],
            'aliases' => [],
        ],
        'StorageStatsData' => [
            'dto' => StorageStatsData::class,
            'label' => 'StorageSyncStatusResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'StorageSyncStatusResource'],
            'aliases' => [],
        ],
        'DailyRowData' => [
            'dto' => DailyRowData::class,
            'label' => 'DailyRowResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'DailyRowResource'],
            'aliases' => [],
        ],
        'VideoTotalsData' => [
            'dto' => VideoTotalsData::class,
            'label' => 'VideoTotalsResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'VideoTotalsResource'],
            'aliases' => [],
        ],
        'ViewerRowData' => [
            'dto' => ViewerRowData::class,
            'label' => 'ViewerRowResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'ViewerRowResource'],
            'aliases' => [],
        ],
        'LiveRowData' => [
            'dto' => LiveRowData::class,
            'label' => 'LiveRowResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'LiveRowResource'],
            'aliases' => [],
        ],
        'FieldSchemaData' => [
            'dto' => FieldSchemaData::class,
            'label' => 'FieldSchemaResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'FieldSchemaResource'],
            'aliases' => [],
        ],
        'TagData' => [
            'dto' => TagData::class,
            'label' => 'TagResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'TagResource'],
            'aliases' => [],
        ],
        'RestreamDestinationData' => [
            'dto' => RestreamDestinationData::class,
            'label' => 'RestreamDestinationResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'RestreamDestinationResource'],
            'aliases' => [],
        ],
        'LiveEventData' => [
            'dto' => LiveEventData::class,
            'label' => 'LiveEventResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'LiveEventResource'],
            'aliases' => [],
        ],
        'LiveEventRegistrationData' => [
            'dto' => LiveEventRegistrationData::class,
            'label' => 'AddedLiveEventRegistrationResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'AddedLiveEventRegistrationResource'],
            'aliases' => [],
        ],
        'StudioGuestLinkData' => [
            'dto' => StudioGuestLinkData::class,
            'label' => 'StudioGuestLinkResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'StudioGuestLinkResource'],
            'aliases' => [],
        ],
        'UsageLiveLevelsData' => [
            'dto' => UsageLiveLevelsData::class,
            'label' => 'TeamUsageResource.live',
            'mode' => 'flat',
            'path' => [...$componentsBase, 'TeamUsageResource', 'properties', 'attributes', 'properties', 'live'],
            'aliases' => [],
        ],
        'WebinarEmailsData' => [
            'dto' => WebinarEmailsData::class,
            'label' => 'TeamUsageResource.live.webinar_emails',
            'mode' => 'flat',
            'path' => [...$componentsBase, 'TeamUsageResource', 'properties', 'attributes', 'properties', 'live', 'properties', 'webinar_emails'],
            'aliases' => [],
        ],
        'UsageStatsData' => [
            'dto' => UsageStatsData::class,
            'label' => 'TeamUsageResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'TeamUsageResource'],
            // `entitlements` is a sub-object; the DTO keeps only its `live_streaming` flag.
            'aliases' => ['entitlements' => 'liveStreaming'],
        ],
        'CostEnvelopeData' => [
            'dto' => CostEnvelopeData::class,
            'label' => 'OperationCost',
            'mode' => 'flat',
            'path' => [...$componentsBase, 'OperationCost'],
            'aliases' => [],
        ],
        'CostMeterData' => [
            'dto' => CostMeterData::class,
            'label' => 'OperationCost.meters.items',
            'mode' => 'flat',
            'path' => [...$componentsBase, 'OperationCost', 'properties', 'meters', 'items'],
            'aliases' => [],
        ],
        'CaptionData' => [
            'dto' => CaptionData::class,
            'label' => 'PlaybackResource.captions.items',
            'mode' => 'flat',
            'path' => [...$componentsBase, 'PlaybackResource', 'properties', 'attributes', 'properties', 'captions', 'items'],
            'aliases' => [],
        ],
        'PlaybackAudioTrackData' => [
            'dto' => PlaybackAudioTrackData::class,
            'label' => 'PlaybackResource.audio_tracks.items',
            'mode' => 'flat',
            'path' => [...$componentsBase, 'PlaybackResource', 'properties', 'attributes', 'properties', 'audio_tracks', 'items'],
            'aliases' => [],
        ],
        'UsageMeterData' => [
            'dto' => UsageMeterData::class,
            'label' => 'TeamUsageResource.meters.items',
            'mode' => 'flat',
            'path' => [...$componentsBase, 'TeamUsageResource', 'properties', 'attributes', 'properties', 'meters', 'items'],
            'aliases' => [],
        ],
        'UsageBudgetData' => [
            'dto' => UsageBudgetData::class,
            'label' => 'TeamUsageResource.budget',
            'mode' => 'flat',
            'path' => [...$componentsBase, 'TeamUsageResource', 'properties', 'attributes', 'properties', 'budget'],
            'aliases' => [],
        ],
        'LiveBridgeData' => [
            'dto' => LiveBridgeData::class,
            'label' => 'LiveStreamResource.bridge',
            'mode' => 'flat',
            'path' => [...$componentsBase, 'LiveStreamResource', 'properties', 'attributes', 'properties', 'bridge'],
            'aliases' => [],
        ],
        'DuplicateVideoData' => [
            'dto' => DuplicateVideoData::class,
            'label' => 'DuplicateContentResource.video',
            'mode' => 'flat',
            'path' => [...$componentsBase, 'DuplicateContentResource', 'properties', 'attributes', 'properties', 'video'],
            'aliases' => [],
        ],
        'SchemaFieldData' => [
            'dto' => SchemaFieldData::class,
            'label' => 'FieldSchemaResource.fields.items',
            'mode' => 'flat',
            'path' => [...$componentsBase, 'FieldSchemaResource', 'properties', 'attributes', 'properties', 'fields', 'items'],
            'aliases' => [],
        ],
        'ViewingTotalsData' => [
            'dto' => ViewingTotalsData::class,
            'label' => 'VideoTotalsResource.on_demand',
            'mode' => 'flat',
            'path' => [...$componentsBase, 'VideoTotalsResource', 'properties', 'attributes', 'properties', 'on_demand'],
            'aliases' => [],
        ],
        'LiveViewingTotalsData' => [
            'dto' => LiveViewingTotalsData::class,
            'label' => 'VideoTotalsResource.live',
            'mode' => 'flat',
            'path' => [...$componentsBase, 'VideoTotalsResource', 'properties', 'attributes', 'properties', 'live'],
            'aliases' => [],
        ],
        'CapabilityData' => [
            'dto' => CapabilityData::class,
            'label' => 'CapabilityResource',
            'mode' => 'jsonapi',
            'path' => [...$componentsBase, 'CapabilityResource'],
            // `cost_model` holds only its meters; `operation` is spread over its method and path.
            'aliases' => ['cost_model' => 'costModelMeters', 'operation' => 'operationMethod'],
        ],
        'SearchResultData' => [
            'dto' => SearchResultData::class,
            // Search answers in plain JSON, not JSON:API. anyOf[0] is the response when the
            // search index is available, and it has every field.
            'label' => 'GET /v1/search 200 (index-available branch)',
            'mode' => 'flat',
            'path' => [
                'paths', '/v1/search', 'get', 'responses', '200',
                'content', 'application/json', 'schema', 'anyOf', '0',
            ],
            // The matching rows come under `data`; the DTO calls them `items`.
            'aliases' => ['data' => 'items'],
        ],
        'ExportVideoData' => [
            'dto' => ExportVideoData::class,
            // One video entry in the export manifest. Only the `/v1/exports/{export}` response
            // defines a real object schema for `videos.items`; the `/videos/{id}/export` one
            // has just a one-element prefixItems tuple. So the check uses this one.
            'label' => 'GET /v1/exports/{export} 200 meta.manifest.videos.items',
            'mode' => 'flat',
            'path' => [
                'paths', '/v1/exports/{export}', 'get', 'responses', '200',
                'content', 'application/vnd.api+json', 'schema',
                'properties', 'meta', 'properties', 'manifest',
                'properties', 'videos', 'items',
            ],
            'aliases' => [],
        ],
    ];
}

/**
 * DTOs this file does not check, each with the reason. The "maps or consciously excludes
 * every DTO" test fails on any DTO under src/Data that is neither mapped above nor listed here.
 *
 * @var array<class-string, string>
 */
const DTO_GATE_EXCLUSIONS = [
    // Values the SDK builds itself; no response schema describes them.
    UploadPlan::class => 'SDK-side upload orchestration value; not a projection of any response schema.',
    UploadProgress::class => 'SDK-side upload progress value; not a projection of any response schema.',
    UploadResult::class => 'SDK-side upload result value; not a projection of any response schema.',
    VideoPageData::class => 'SDK-side page of VideoData with the list meta; its items are checked as VideoData.',
    CapabilitiesData::class => 'Part of the capabilities answer; CapabilitiesFakeTest holds its body to the spec and reads every field.',
    CapabilitiesMetaData::class => 'Part of the capabilities answer; CapabilitiesFakeTest holds its body to the spec and reads every field.',
    CapabilitiesPlanData::class => 'Part of the capabilities answer; CapabilitiesFakeTest holds its body to the spec and reads every field.',
    CapabilitiesTestAccountData::class => 'Part of the capabilities answer; CapabilitiesFakeTest holds its body to the spec and reads every field.',
    WireAttributes::class => 'The internal reader the DTOs read the wire through; not a DTO.',

    // The spec describes these too loosely to check, or only inside another resource.
    WebhookEndpointData::class => 'FINDING: WebhookEndpointResource in the frozen spec is an attribute-less stub (only id/type); the response schema declares none of the fields the endpoint actually returns (url, subscriptions, status, is_default, timestamps), so there is no attribute schema to gate the DTO against.',
    WebhookSecretData::class => 'FINDING: the one-time `signing_secret` this DTO carries appears nowhere in the frozen spec, and its source WebhookEndpointResource is an attribute-less stub; nothing to gate against.',
    ExportObjectData::class => 'FINDING: the export manifest pins `objects.items` as the open schema `{}` in every response variant, so the object-entry field set is unconstrained by the contract; nothing to gate against.',
    ExportManifestData::class => 'The manifest is a flattening projection of a bespoke, example-derived inline shape (nested export{} and counts{} groups plus arrays collapsed into flat scalars); it mirrors no 1:1 field schema. Its gate-able child element is covered by ExportVideoData.',
    LiveTranscriptData::class => 'Nested projection of LivePlaybackResource.attributes.transcript, not a standalone resource schema.',
    CreatedByData::class => 'Nested projection of the `created_by` attribute on team-owned resources, not a standalone resource schema.',
    LiveTranscriptConnectionData::class => 'Nested projection of LivePlaybackResource.attributes.transcript.connection, not a standalone resource schema.',
];

function dtoCamelCase(string $snake): string
{
    $parts = explode('_', $snake);
    $head = array_shift($parts);

    return $head.implode('', array_map(ucfirst(...), $parts));
}

/**
 * @param  array{mode: string, path: list<string>}  $mapping
 * @return list<string>
 */
function dtoSpecFieldKeys(array $mapping): array
{
    $node = OpenApiSpec::node($mapping['path']);

    if ($mapping['mode'] === 'jsonapi') {
        $attributes = $node['properties']['attributes']['properties'] ?? null;
        Assert::assertIsArray(
            $attributes,
            'Mapped JSON:API schema at '.implode(' -> ', $mapping['path']).
            ' has no properties.attributes.properties; the resource shape changed.'
        );

        return array_keys($attributes);
    }

    $properties = $node['properties'] ?? null;
    Assert::assertIsArray(
        $properties,
        'Mapped flat schema at '.implode(' -> ', $mapping['path']).' has no properties.'
    );

    return array_keys($properties);
}

/**
 * @param  class-string  $dto
 * @return list<string>
 */
function dtoConstructorParameters(string $dto): array
{
    $constructor = new ReflectionClass($dto)->getConstructor();

    if (! $constructor instanceof ReflectionMethod) {
        return [];
    }

    return array_map(
        static fn (ReflectionParameter $p): string => $p->getName(),
        $constructor->getParameters(),
    );
}

/**
 * Parameters that don't match a spec attribute one to one. An extra parameter missing
 * from this list fails check 2.
 *
 * @var array<string, array<string, string>>
 */
const DTO_DERIVED_PARAMETERS = [
    'CapabilityData' => [
        'operationPath' => 'Flattened from attributes.operation.path (sibling of the operation->operationMethod alias).',
    ],
    'VideoData' => [
        'renditionIds' => 'Resource-identifier ids from relationships.renditions.data.',
        'assetIds' => 'Resource-identifier ids from relationships.assets.data.',
        'latestProcessingJobId' => 'Resource-identifier id from relationships.latest_processing_job.data.id.',
        'renditions' => 'Full RenditionData DTOs hydrated from the top-level `included` array.',
        'availableActions' => 'Action slugs from data.meta.available_actions.',
    ],
    'FolderData' => [
        'subfolders' => 'Full FolderData DTOs hydrated from `included`, for the ids in relationships.subfolders.data.',
        'videos' => 'Full VideoData DTOs hydrated from `included`, for the ids in relationships.videos.data.',
        'subfoldersCount' => 'From the top-level meta.subfolders_count of the folder show response.',
        'videosCount' => 'From the top-level meta.videos_count of the folder show response.',
    ],
    'OperationData' => [
        'teamId' => 'From `team_id` of ExportOperationResource; the plain OperationResource has no such attribute.',
        'createdBy' => 'From `created_by` of ExportOperationResource; the plain OperationResource has no such attribute.',
        'rollupVideos' => 'From `rollup.videos` of ExportOperationResource; the plain OperationResource has no such attribute.',
        'rollupObjects' => 'From `rollup.objects` of ExportOperationResource.',
        'progressStages' => 'Flattened from attributes.progress.stages (sibling of the progress->progressPercentage alias).',
        'errorReason' => 'Flattened from attributes.error.reason (sibling of the error->errorClass alias).',
    ],
    'LiveStreamData' => [
        'ingestServerUrl' => 'Flattened from LiveStreamCredentialResource.attributes.ingest.server_url; disclosed once on reserve, absent from the base resource.',
        'ingestStreamKey' => 'Flattened from LiveStreamCredentialResource.attributes.ingest.stream_key; disclosed once on reserve.',
        'availableActions' => 'Action slugs from data.meta.available_actions.',
    ],
    'LiveEventData' => [
        'ingestServerUrl' => 'From the create response\'s document meta.ingest.server_url; only an `encoder` event\'s create answer carries it.',
        'ingestStreamKey' => 'From the create response\'s document meta.ingest.stream_key; disclosed once, on create.',
    ],
    'ImportData' => [
        'rollupLanded' => 'Flattened from attributes.rollup.landed (sibling of the rollup->rollupTotal alias).',
        'rollupFailed' => 'Flattened from attributes.rollup.failed.',
        'rollupSkipped' => 'Flattened from attributes.rollup.skipped.',
        'pollAfterSeconds' => 'Read from the top-level document meta.poll_after_seconds; the import resource carries no per-attribute poll hint.',
    ],
];

/**
 * Attributes check 3 skips, each with the reason the spec and the DTO differ.
 *
 * @var array<string, array<string, string>>
 */
const DTO_NULLABILITY_EXCEPTIONS = [
    'OperationData' => [
        'progress' => 'The required `progress` object is spread over scalar parameters; `progress.percentage` inside it is null until the server reports one.',
    ],
    'WatchLinkData' => [
        'url' => 'Required only on the created link; a listed link reads through the same DTO and has no `url`.',
    ],
    'LiveEventRegistrationData' => [
        'join_url' => 'Required only on the added registration; a read or a list reads through the same DTO and has no `join_url`.',
    ],
    'FolderShareLinkData' => [
        'url' => 'Required only on the created link; a listed link reads through the same DTO and has no `url`.',
    ],
    'SearchResultData' => [
        'overage' => 'Required only in the index-available branch the mapping reads; the index-unavailable branch omits it.',
    ],
    'WebhookDeliveryAttemptData' => [
        'event' => 'A Lakeview deployed before the field was added does not send it, and delivery attempts must still read there.',
    ],
    'UsageMeterData' => [
        'unit' => 'A Lakeview deployed before the field was added does not send it, and usage must still read there.',
    ],
];

/**
 * The schema node that holds the attribute `properties` and their `required` list.
 *
 * @param  array{mode: string, path: list<string>}  $mapping
 * @return array<string, mixed>
 */
function dtoSpecFieldHolder(array $mapping): array
{
    $node = OpenApiSpec::node($mapping['path']);

    return $mapping['mode'] === 'jsonapi' ? $node['properties']['attributes'] : $node;
}

/**
 * @param  array<string, mixed>  $attribute
 */
function dtoSpecDeclaresNull(array $attribute): bool
{
    foreach ($attribute['anyOf'] ?? [] as $branch) {
        if (dtoSpecDeclaresNull($branch)) {
            return true;
        }
    }

    return in_array('null', (array) ($attribute['type'] ?? []), true);
}

dataset('dtoSchemaMappings', array_map(
    static fn (string $name): array => [$name],
    array_keys(dtoSchemaMappings()),
));

it('carries a DTO constructor parameter for every attribute the frozen contract declares', function (string $name): void {
    $mapping = dtoSchemaMappings()[$name];

    $specKeys = dtoSpecFieldKeys($mapping);
    $params = dtoConstructorParameters($mapping['dto']);
    $dto = $mapping['dto'];

    foreach ($specKeys as $key) {
        $expected = $mapping['aliases'][$key] ?? dtoCamelCase($key);

        Assert::assertContains(
            $expected,
            $params,
            "The frozen contract schema `{$mapping['label']}` declares attribute `{$key}` ".
            "(expected as constructor parameter `\${$expected}`), but {$dto} does not carry it. ".
            'The frozen contract grew an attribute the DTO is silently dropping: add the '.
            'parameter, or record a rename in the mapping aliases.'
        );
    }
})->with('dtoSchemaMappings');

it('accounts for every DTO constructor parameter against the frozen contract', function (string $name): void {
    $mapping = dtoSchemaMappings()[$name];

    $specKeys = dtoSpecFieldKeys($mapping);
    $params = dtoConstructorParameters($mapping['dto']);
    $dto = $mapping['dto'];

    $expectedFromSpec = array_map(
        static fn (string $key): string => $mapping['aliases'][$key] ?? dtoCamelCase($key),
        $specKeys,
    );

    $derived = DTO_DERIVED_PARAMETERS[$name] ?? [];

    foreach ($params as $param) {
        $accounted = $param === 'id'
            || in_array($param, $expectedFromSpec, true)
            || array_key_exists($param, $derived);

        Assert::assertTrue(
            $accounted,
            "{$dto} carries constructor parameter `\${$param}`, which maps to no attribute in ".
            "the frozen contract schema `{$mapping['label']}`, is not the resource `id`, and is ".
            'not in the DTO_DERIVED_PARAMETERS allowlist. The DTO carries a field the frozen '.
            'contract does not define: remove it, correct its name to match the spec attribute, '.
            'or allowlist it as an SDK-side/derived field with a justification.'
        );
    }
})->with('dtoSchemaMappings');

it('agrees with the frozen contract on which attributes can be null', function (string $name): void {
    $mapping = dtoSchemaMappings()[$name];
    $holder = dtoSpecFieldHolder($mapping);
    $required = $holder['required'] ?? [];
    $exceptions = DTO_NULLABILITY_EXCEPTIONS[$name] ?? [];
    $dto = $mapping['dto'];

    foreach (new ReflectionMethod($dto, '__construct')->getParameters() as $parameter) {
        $allowsNull[$parameter->getName()] = $parameter->allowsNull();
    }

    foreach ($holder['properties'] as $key => $attribute) {
        if (array_key_exists($key, $exceptions)) {
            continue;
        }

        $parameter = $mapping['aliases'][$key] ?? dtoCamelCase($key);

        if (dtoSpecDeclaresNull($attribute)) {
            Assert::assertTrue(
                $allowsNull[$parameter],
                "The frozen contract schema `{$mapping['label']}` types `{$key}` with `null`, but ".
                "{$dto}::\${$parameter} cannot be null, so a null from the server breaks the DTO."
            );

            continue;
        }

        if (in_array($key, $required, true)) {
            Assert::assertFalse(
                $allowsNull[$parameter],
                "The frozen contract schema `{$mapping['label']}` requires `{$key}` and never types it ".
                "`null`, but {$dto}::\${$parameter} is nullable. Make it required, or record why in ".
                'DTO_NULLABILITY_EXCEPTIONS.'
            );
        }
    }
})->with('dtoSchemaMappings');

it('maps or consciously excludes every DTO under src/Data, so none escapes the gate', function (): void {
    $root = dirname(__DIR__, 2).'/src/Data';
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
    );

    $mappedClasses = array_map(
        static fn (array $mapping): string => $mapping['dto'],
        dtoSchemaMappings(),
    );

    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $fqcn = 'Lakeview\\Sdk\\Data\\'.$file->getBasename('.php');

        // Skips traits and interfaces (e.g. SerializesToArray): they are not DTOs.
        if (! class_exists($fqcn)) {
            continue;
        }

        $isMapped = in_array($fqcn, $mappedClasses, true);
        $isExcluded = array_key_exists($fqcn, DTO_GATE_EXCLUSIONS);

        Assert::assertTrue(
            $isMapped || $isExcluded,
            "{$fqcn} is a DTO under src/Data that is neither field-gated in dtoSchemaMappings() ".
            'nor listed in DTO_GATE_EXCLUSIONS. A DTO has been added without wiring it into the '.
            'spec-conformance gate: map it to its schema, or exclude it with a documented reason.'
        );

        Assert::assertFalse(
            $isMapped && $isExcluded,
            "{$fqcn} is both mapped and excluded; a DTO must be exactly one of the two."
        );
    }
});
