#!/usr/bin/env php
<?php

declare(strict_types=1);

// Writes, from api.json, the hub's reading of the API spec:
//   - the request classes under src/Requests: one Saloon request per API operation, and
//     one more for the dry run of each operation that has one;
//   - the Data classes under src/Data;
//   - one trait per resource under src/Resources/Generated, with the methods that only
//     send one request and return its answer.
//
//   php scripts/generate.php           write the files
//   php scripts/generate.php --check   exit 1 when a file differs from what would be written

// The class of each operation's request, under Lakeview\Sdk\Requests. Callers
// fake these by name, so a name here never changes.
const REQUESTS = [
    'v1.team.tokens.index' => 'ApiTokens\\ListApiTokensRequest',
    'v1.team.tokens.destroy' => 'ApiTokens\\DeleteApiTokenRequest',
    'v1.videos.assets.index' => 'Assets\\ListVideoAssetsRequest',
    'v1.videos.assets.store' => 'Assets\\AttachAssetRequest',
    'v1.assets.show' => 'Assets\\GetAssetRequest',
    'v1.assets.update' => 'Assets\\UpdateAssetRequest',
    'v1.assets.destroy' => 'Assets\\DeleteAssetRequest',
    'v1.videos.captionTranslations.store' => 'Videos\\RequestCaptionTranslationRequest',
    'v1.videos.audio-track-uploads.store' => 'Videos\\CreateAudioTrackUploadRequest',
    'v1.videos.audio-track-uploads.finalize' => 'Videos\\FinalizeAudioTrackUploadRequest',
    'v1.audio-tracks.update' => 'AudioTracks\\UpdateAudioTrackRequest',
    'v1.screenings.cancel' => 'Screenings\\CancelScreeningRequest',
    'v1.capabilities.index' => 'GetCapabilitiesRequest',
    'v1.videos.chapters.update' => 'Videos\\ReplaceVideoChaptersRequest',
    'v1.daily-rows.index' => 'Stats\\ListDailyRowsRequest',
    'v1.videos.export' => 'Exports\\ExportVideoRequest',
    'v1.exports.store' => 'Exports\\CreateExportRequest',
    'v1.exports.show' => 'Exports\\GetExportRequest',
    'v1.field-schemas.index' => 'FieldSchemas\\ListFieldSchemasRequest',
    'v1.folders.share-links.index' => 'Folders\\ListFolderShareLinksRequest',
    'v1.folders.share-links.store' => 'Folders\\CreateFolderShareLinkRequest',
    'v1.folder-share-links.destroy' => 'Folders\\DeleteFolderShareLinkRequest',
    'v1.folders.index' => 'Folders\\ListFoldersRequest',
    'v1.folders.store' => 'Folders\\CreateFolderRequest',
    'v1.folders.show' => 'Folders\\GetFolderRequest',
    'v1.folders.update' => 'Folders\\UpdateFolderRequest',
    'v1.folders.destroy' => 'Folders\\DeleteFolderRequest',
    'v1.folders.parent.update' => 'Folders\\MoveFolderRequest',
    'v1.imports.store' => 'Imports\\CreateImportRequest',
    'v1.imports.show' => 'Imports\\GetImportRequest',
    'v1.live-streams.recording.update' => 'LiveStreams\\LinkLiveStreamRecordingRequest',
    'v1.live-events.registrations.index' => 'LiveEvents\\ListLiveEventRegistrationsRequest',
    'v1.live-events.registrations.store' => 'LiveEvents\\CreateLiveEventRegistrationRequest',
    'v1.live-events.registrations.show' => 'LiveEvents\\GetLiveEventRegistrationRequest',
    'v1.live-events.registrations.destroy' => 'LiveEvents\\DeleteLiveEventRegistrationRequest',
    'v1.live-events.index' => 'LiveEvents\\ListLiveEventsRequest',
    'v1.live-events.store' => 'LiveEvents\\CreateLiveEventRequest',
    'v1.live-events.show' => 'LiveEvents\\GetLiveEventRequest',
    'v1.live-events.update' => 'LiveEvents\\UpdateLiveEventRequest',
    'v1.live-events.reschedule' => 'LiveEvents\\RescheduleLiveEventRequest',
    'v1.live-events.cancel' => 'LiveEvents\\CancelLiveEventRequest',
    'v1.live-events.studio.guest-link.store' => 'LiveEvents\\CreateStudioGuestLinkRequest',
    'v1.live-events.studio.guest-link.destroy' => 'LiveEvents\\RevokeStudioGuestLinkRequest',
    'v1.live-streams.host-preview-grant.store' => 'LiveStreams\\CreateHostPreviewGrantRequest',
    'v1.live-rows.index' => 'Stats\\ListLiveRowsRequest',
    'v1.live-streams.index' => 'LiveStreams\\ListLiveStreamsRequest',
    'v1.live-streams.store' => 'LiveStreams\\CreateLiveStreamRequest',
    'v1.live-streams.show' => 'LiveStreams\\GetLiveStreamRequest',
    'v1.live-streams.meeting' => 'LiveStreams\\CreateMeetingBridgeRequest',
    'v1.live-streams.go-live' => 'LiveStreams\\GoLiveRequest',
    'v1.live-streams.end' => 'LiveStreams\\EndLiveStreamRequest',
    'v1.live-streams.custom-fields.update' => 'LiveStreams\\UpdateLiveStreamCustomFieldsRequest',
    'v1.live-streams.playback.show' => 'LiveStreams\\GetLivePlaybackRequest',
    'v1.live-streams.no-recording.store' => 'LiveStreams\\MarkLiveStreamNoRecordingRequest',
    'v1.operations.show' => 'Operations\\GetOperationRequest',
    'v1.operations.cancel' => 'Operations\\CancelOperationRequest',
    'v1.videos.public-link.show' => 'Videos\\GetPublicLinkRequest',
    'v1.videos.public-link.update' => 'Videos\\TurnOnPublicLinkRequest',
    'v1.videos.public-link.destroy' => 'Videos\\DeletePublicLinkRequest',
    'v1.videos.renditions.index' => 'Videos\\ListVideoRenditionsRequest',
    'v1.renditions.show' => 'Renditions\\ShowRenditionRequest',
    'v1.live-streams.restream-destinations.index' => 'LiveStreams\\ListRestreamDestinationsRequest',
    'v1.live-streams.restream-destinations.store' => 'LiveStreams\\AddRestreamDestinationRequest',
    'v1.live-streams.restream-destinations.update' => 'LiveStreams\\ChangeRestreamDestinationRequest',
    'v1.live-streams.restream-destinations.destroy' => 'LiveStreams\\RemoveRestreamDestinationRequest',
    'v1.videos.retranscribe' => 'Videos\\RetranscribeVideoRequest',
    'v1.imports.retry' => 'Imports\\RetryImportRequest',
    'v1.screenings.hls-links.index' => 'Screenings\\ListHlsLinksRequest',
    'v1.screenings.hls-links.store' => 'Screenings\\CreateHlsLinkRequest',
    'v1.screenings.playback.show' => 'Screenings\\GetScreeningPlaybackRequest',
    'v1.screenings.index' => 'Screenings\\ListScreeningsRequest',
    'v1.screenings.store' => 'Screenings\\CreateScreeningRequest',
    'v1.screenings.show' => 'Screenings\\GetScreeningRequest',
    'v1.screenings.update' => 'Screenings\\UpdateScreeningRequest',
    'v1.tags.index' => 'Tags\\ListTagsRequest',
    'v1.tags.update' => 'Tags\\UpdateTagRequest',
    'v1.tags.destroy' => 'Tags\\DeleteTagRequest',
    'v1.team.usage' => 'Team\\GetTeamUsageRequest',
    'v1.team.storage' => 'Team\\GetTeamStorageRequest',
    'v1.team.embed-origins' => 'Team\\GetTeamEmbedOriginsRequest',
    'v1.team.embed-origins.store' => 'Team\\AddTeamEmbedOriginRequest',
    'v1.team.embed-origins.destroy' => 'Team\\RemoveTeamEmbedOriginRequest',
    'v1.team.overage-budget.show' => 'Team\\GetTeamOverageBudgetRequest',
    'v1.team.overage-budget.update' => 'Team\\UpdateTeamOverageBudgetRequest',
    'v1.test-accounts.store' => 'TestAccounts\\CreateTestAccountRequest',
    'v1.videos.transcribeAnyway' => 'Videos\\TranscribeVideoAnywayRequest',
    'v1.videos.transcript.export' => 'Videos\\ExportVideoTranscriptRequest',
    'v1.videos.transcript.show' => 'Videos\\GetVideoTranscriptRequest',
    'v1.videos.transcript.update' => 'Videos\\UpdateVideoTranscriptRequest',
    'v1.live-streams.scheduled-start.update' => 'LiveStreams\\UpdateLiveStreamScheduledStartRequest',
    'v1.uploads.duplicate-check' => 'Uploads\\CheckDuplicateUploadRequest',
    'v1.uploads.show' => 'Uploads\\GetUploadSessionRequest',
    'v1.uploads.resume' => 'Uploads\\ResumeUploadSessionRequest',
    'v1.uploads.store' => 'Uploads\\CreateUploadSessionRequest',
    'v1.uploads.finalize' => 'Uploads\\FinalizeUploadSessionRequest',
    'v1.uploads.cancel' => 'Uploads\\CancelUploadSessionRequest',
    'v1.videos.totals.show' => 'Videos\\GetVideoTotalsRequest',
    'v1.search' => 'Search\\SearchRequest',
    'v1.videos.index' => 'Videos\\ListVideosRequest',
    'v1.videos.store' => 'Videos\\CreateVideoRequest',
    'v1.videos.show' => 'Videos\\GetVideoRequest',
    'v1.videos.destroy' => 'Videos\\DeleteVideoRequest',
    'v1.videos.update' => 'Videos\\UpdateVideoRequest',
    'v1.videos.playback.show' => 'Videos\\GetVideoPlaybackRequest',
    'v1.videos.archive' => 'Videos\\ArchiveVideoRequest',
    'v1.videos.folder.update' => 'Videos\\MoveVideoToFolderRequest',
    'v1.videos.reprocess' => 'Videos\\ReprocessVideoRequest',
    'v1.videos.retryFailed' => 'Videos\\RetryFailedVideoRequest',
    'v1.videos.replaceSource' => 'Videos\\ReplaceVideoSourceRequest',
    'v1.videos.viewers.index' => 'Videos\\ListVideoViewersRequest',
    'v1.videos.watch-links.index' => 'Videos\\ListWatchLinksRequest',
    'v1.videos.watch-links.store' => 'Videos\\CreateWatchLinkRequest',
    'v1.watch-links.destroy' => 'Videos\\DeleteWatchLinkRequest',
    'v1.team.webhook.dead-letters.index' => 'WebhookEndpoints\\ListWebhookDeadLettersRequest',
    'v1.team.webhook.dead-letters.replay' => 'WebhookEndpoints\\ReplayWebhookDeadLetterRequest',
    'v1.team.webhook.delivery-attempts.index' => 'WebhookEndpoints\\ListWebhookDeliveryAttemptsRequest',
    'v1.webhook-endpoints.index' => 'WebhookEndpoints\\ListWebhookEndpointsRequest',
    'v1.webhook-endpoints.store' => 'WebhookEndpoints\\CreateWebhookEndpointRequest',
    'v1.webhook-endpoints.show' => 'WebhookEndpoints\\GetWebhookEndpointRequest',
    'v1.webhook-endpoints.update' => 'WebhookEndpoints\\UpdateWebhookEndpointRequest',
    'v1.webhook-endpoints.destroy' => 'WebhookEndpoints\\DeleteWebhookEndpointRequest',
    'v1.webhook-endpoints.secret.rotate' => 'WebhookEndpoints\\RotateWebhookEndpointSecretRequest',
];

const PREVIEWS = [
    'v1.uploads.store' => 'Uploads\\PreviewUploadSessionRequest',
    'v1.videos.retryFailed' => 'Videos\\PreviewRetryFailedVideoRequest',
    'v1.videos.captionTranslations.store' => 'Videos\\PreviewCaptionTranslationRequest',
    'v1.videos.reprocess' => 'Videos\\PreviewReprocessVideoRequest',
    'v1.videos.transcribeAnyway' => 'Videos\\PreviewTranscribeVideoAnywayRequest',
    'v1.videos.retranscribe' => 'Videos\\PreviewRetranscribeVideoRequest',
];

// Operations whose request is written by hand in src/Requests: each sends a file as a
// multipart body, which api.json does not describe.
const HAND_WRITTEN = [
    'v1.videos.assets.store',
    'v1.assets.update',
];

// Answers read by a class written by hand, each with the method that reads it. A whole
// answer (one with no `data` around it) goes to the method as one array; any other is
// handed over as its `data`, `included` and `meta`.
const HAND_READ_ANSWERS = [
    'v1.capabilities.index' => 'CapabilitiesData::fromDocument',
    'v1.search' => 'SearchResultData::fromResponse',
    'v1.uploads.resume' => 'UploadPlan::fromJsonApi',
    'v1.uploads.store' => 'UploadPlan::fromJsonApi',
    'v1.videos.audio-track-uploads.store' => 'UploadPlan::fromJsonApi',
    'v1.videos.export' => 'ExportManifestData::fromArray',
];

// Requests sent without a token, and once only: the server keys no idempotency on a
// call without a token, so a retry after a lost answer would do the work twice.
const WITHOUT_TOKEN = ['v1.test-accounts.store'];

// The spec types these query parameters as one string. The API reads each as a
// comma-separated list, so the request takes an array.
const COMMA_LISTS = ['filter[tags]', 'filter[origin]', 'filter[custom_fields_missing]', 'tiers'];

// A path parameter whose constructor argument is not its own name with `Id` added.
const PATH_IDS = [
];

// Requests that name their body something other than `$payload`.
const BODY_ARGUMENTS = [
    'v1.videos.watch-links.store' => 'attributes',
    'v1.screenings.hls-links.store' => 'attributes',
    'v1.folders.share-links.store' => 'attributes',
];

// Requests that take the caller's own Idempotency-Key.
const TAKES_IDEMPOTENCY_KEY = [
    'v1.live-events.store',
    'v1.live-events.registrations.store',
    'v1.live-streams.store',
    'v1.screenings.store',
];

// Requests whose body holds a credential, kept out of stack traces.
const SENSITIVE_BODIES = [
    'v1.live-streams.restream-destinations.store',
    'v1.live-streams.restream-destinations.update',
];

// The spec describes `include` only in its introduction, so the calls that
// take it are named here.
const TAKES_INCLUDE = ['v1.videos.show', 'v1.folders.show'];

// The Data class that reads a model, where it is not the model's name with
// `Data` in place of `Resource`.
const DATA_CLASSES = [
    'AddedLiveEventRegistrationResource' => 'LiveEventRegistrationData',
    'CreatedFolderShareLinkResource' => 'FolderShareLinkData',
    'CreatedWatchLinkResource' => 'WatchLinkData',
    'ExportOperationResource' => 'OperationData',
    'ImportOperationResource' => 'ImportData',
    'LiveStreamCredentialResource' => 'LiveStreamData',
    'StorageSyncStatusResource' => 'StorageStatsData',
    'TeamUsageResource' => 'UsageStatsData',
];

// The Data class of an object the spec writes inside a model, by the model and
// the path of the field. `created_by` is the same object in every model. An
// object with no name here is read as a plain array.
const INLINE_DATA = [
    'created_by' => 'CreatedByData',
    'CapabilityResource.cost_model' => 'CapabilityCostModelData',
    'CapabilityResource.cost_model.meters' => 'CapabilityMeterData',
    'CapabilityResource.operation' => 'CapabilityOperationData',
    'ChaptersResource.chapters' => 'ChapterData',
    'DuplicateContentResource.video' => 'DuplicateVideoData',
    'ExportOperationResource.error' => 'OperationErrorData',
    'ExportOperationResource.rollup' => 'ExportRollupData',
    'FieldSchemaResource.fields' => 'SchemaFieldData',
    'ImportOperationResource.failures' => 'ImportFailureData',
    'ImportOperationResource.rollup' => 'ImportRollupData',
    'LivePlaybackResource.transcript' => 'LiveTranscriptData',
    'LivePlaybackResource.transcript.connection' => 'LiveTranscriptConnectionData',
    'LiveStreamCredentialResource.bridge' => 'LiveBridgeData',
    'LiveStreamCredentialResource.ingest' => 'LiveIngestData',
    'LiveStreamResource.bridge' => 'LiveBridgeData',
    'OperationResource.error' => 'OperationErrorData',
    'OperationResource.progress' => 'OperationProgressData',
    'PlaybackResource.captions' => 'CaptionData',
    'PlaybackResource.audio_tracks' => 'PlaybackAudioTrackData',
    'ScreeningResource.items' => 'ScreeningItemData',
    'TeamUsageResource.meters' => 'UsageMeterData',
    'TeamUsageResource.budget' => 'UsageBudgetData',
    'TeamUsageResource.entitlements' => 'UsageEntitlementsData',
    'TeamUsageResource.live' => 'UsageLiveLevelsData',
    'TeamUsageResource.live.webinar_emails' => 'WebinarEmailsData',
    'TranscriptResource.segments' => 'TranscriptSegmentData',
    'VideoTotalsResource.whole' => 'ViewingTotalsData',
    'VideoTotalsResource.on_demand' => 'ViewingTotalsData',
    'VideoTotalsResource.live' => 'LiveViewingTotalsData',
];

// A property that is not its field's name in camel case.
const PROPERTY_NAMES = [
    'AssetData.type' => 'assetType',
];

// Fields that hold a credential, kept out of stack traces.
const SENSITIVE_FIELDS = [
    'FolderShareLinkData' => ['url'],
    'HlsLinkData' => ['url'],
    'LiveEventData' => ['meta'],
    'LiveIngestData' => ['stream_key'],
    'LiveEventRegistrationData' => ['join_url'],
    'PublicLinkData' => ['url'],
    'StudioGuestLinkData' => ['url'],
    'TestAccountData' => ['token', 'claim_url', 'claude_mcp_add'],
    'WatchLinkData' => ['url'],
    'WebhookEndpointData' => ['signing_secret'],
];

// Resource methods written by hand in src/Resources, as `resource.method` of api.json:
// each takes other arguments than its request, or does more than send it.
const HAND_WRITTEN_METHODS = [
    'assets.attach',
    'assets.update',
    'exports.library',
    'exports.manifestForVideo',
    'folders.list',
    'imports.createFromUrl',
    'team.addEmbedOrigin',
    'uploads.resume',
    'videos.list',
    'videos.replaceSource',
    'audioTracks.upload',
    'folders.move',
    'liveEvents.createRegistration',
    'liveEvents.reschedule',
    'liveStreams.linkRecording',
    'liveStreams.updateScheduledStart',
    'operations.wait',
    'team.updateOverageBudgetCents',
    'uploads.start',
    'videos.correctTranscript',
    'videos.moveToFolder',
    'videos.renameTag',
    'videos.replaceChapters',
    'videos.requestCaptionTranslations',
    'videos.retranscribe',
];

// Methods that name their body something other than their request does.
const METHOD_BODY_ARGUMENTS = [
    'audioTracks.update' => 'attributes',
    'folders.create' => 'attributes',
    'folders.update' => 'attributes',
    'videos.create' => 'attributes',
    'videos.update' => 'attributes',
];

// The namespaces the generated classes import from.
const SDK = 'Lakeview\\Sdk\\';
const SALOON = 'Saloon\\';

const HEADER = "<?php\n\n// Generated by scripts/generate.php from api.json. Do not edit.\n\ndeclare(strict_types=1);\n\n";

function camel(string $name): string
{
    return lcfirst(str_replace(' ', '', ucwords(str_replace(['_', '-'], ' ', $name))));
}

/** The constructor argument of a path parameter: `{video}` is `$videoId`. */
function pathId(string $name): string
{
    $name = PATH_IDS[$name] ?? $name;

    return str_ends_with($name, 'Id') ? $name : $name.'Id';
}

/** The constructor argument of a query parameter: `filter[viewer_ref]` is `$viewerRef`. */
function queryArgument(string $wire): string
{
    return camel(preg_replace(['/^filter\[(.*)\]$/', '/\.<key>$/', '/\[\]$/'], ['$1', '', ''], $wire));
}

/**
 * The query parameters of an operation, each with its constructor argument (PHP type,
 * name, default, PHPDoc type) and the PHP that gives the value to send, or null to
 * leave it out. A `map` parameter stands for one filter per key the caller names.
 *
 * @param  array<string, mixed>  $operation
 * @return list<array{wire: string, name: string, type: string, default: ?string, doc: ?string, value: string, map: bool, required: bool}>
 */
function queryParameters(array $operation): array
{
    $parameters = [];
    foreach ($operation['query'] as $parameter) {
        $wire = $parameter['name'];
        $name = queryArgument($wire);
        $get = '$this->'.$name;
        $required = $parameter['required'];
        [$type, $default, $doc, $value] = match (true) {
            str_contains($wire, '<key>') => ['array', '[]', 'array<string, string|int|float|bool|list<string>>', $get],
            in_array($wire, COMMA_LISTS, true) => ['array', '[]', 'list<string>', "{$get} === [] ? null : implode(',', {$get})"],
            $parameter['kind'] === 'array' => ['array', '[]', 'list<string>', "{$get} === [] ? null : {$get}"],
            // The server reads the word `null` as "the ones with none"; false leaves the filter out.
            $parameter['null_word'] ?? false => ['string|false|null', 'false', null, "{$get} === false ? null : ({$get} ?? 'null')"],
            ($parameter['enum'] ?? []) === ['true'] => ['bool', 'false', null, "{$get} ? 'true' : null"],
            $parameter['kind'] === 'boolean' && ($parameter['nullable'] ?? false) => ['bool', 'false', null, "{$get} ? '1' : null"],
            $parameter['kind'] === 'boolean' => ['bool', 'false', null, "{$get} ? 'true' : null"],
            $parameter['kind'] === 'integer' => ['?int', 'null', null, "{$get} === null ? null : (string) {$get}"],
            in_array($parameter['kind'], ['string', 'ref'], true) => $required ? ['string', null, null, $get] : ['?string', 'null', null, $get],
            default => throw new RuntimeException("generate: no rule for the {$parameter['kind']} query parameter {$wire} of {$operation['operation_id']}"),
        };
        $parameters[] = ['wire' => str_replace('[]', '', $wire), 'name' => $name, 'type' => $type, 'default' => $default, 'doc' => $doc, 'value' => $value, 'map' => str_contains($wire, '<key>'), 'required' => $required];
    }

    return $parameters;
}

/**
 * A type of api.json as PHPStan writes it, for the array a caller passes as a request body.
 *
 * @param  array<string, mixed>  $type
 * @param  array<string, array<string, mixed>>  $schemas
 */
function phpDocType(array $type, array $schemas): string
{
    if ($type['kind'] === 'ref') {
        $type = [...$schemas[$type['schema']], 'nullable' => $type['nullable'] ?? false];
    }

    $text = match ($type['kind']) {
        'string' => 'string',
        'integer' => 'int',
        'number' => 'float',
        'boolean' => 'bool',
        'array' => 'list<'.(isset($type['items']) ? phpDocType($type['items'], $schemas) : 'mixed').'>',
        'object' => arrayShape($type['fields'], $schemas),
        'map' => 'array<string, '.(isset($type['values']) ? phpDocType($type['values'], $schemas) : 'mixed').'>',
        'union' => implode('|', array_unique(array_map(fn (array $option): string => phpDocType($option, $schemas), $type['options']))),
        default => 'mixed',
    };

    if (! ($type['nullable'] ?? false) || $text === 'mixed') {
        return $text;
    }

    return str_contains($text, '|') ? $text.'|null' : '?'.$text;
}

/**
 * @param  list<array<string, mixed>>  $fields
 * @param  array<string, array<string, mixed>>  $schemas
 */
function arrayShape(array $fields, array $schemas): string
{
    $entries = array_map(
        fn (array $field): string => $field['name'].($field['required'] ? '' : '?').': '.phpDocType($field, $schemas),
        $fields,
    );

    return $entries === [] ? 'array<string, mixed>' : 'array{'.implode(', ', $entries).'}';
}

/**
 * One request class as PHP source.
 *
 * @param  array<string, mixed>  $operation
 * @param  array<string, array<string, mixed>>  $schemas
 */
function requestClass(array $operation, string $class, bool $preview, array $schemas): string
{
    $id = $operation['operation_id'];
    $separator = strrpos($class, '\\');
    $namespace = SDK.'Requests'.($separator === false ? '' : '\\'.substr($class, 0, $separator));
    $name = $separator === false ? $class : substr($class, $separator + 1);

    $imports = ['Override', SALOON.'Enums\\Method', SALOON.'Http\\Request'];
    $traits = [];
    $interfaces = [];
    $arguments = [];
    $methods = [];
    $protected = [];

    $argumentDocs = [];
    foreach (requestArguments($operation, $preview, $schemas) as $argument) {
        $arguments[] = ($argument['sensitive'] ? '#[SensitiveParameter] ' : '')
            .($argument['name'] === 'idempotencyKey' ? '' : 'private readonly ')
            .$argument['type'].' $'.$argument['name'].($argument['default'] === null ? '' : ' = '.$argument['default']);
        if ($argument['doc'] !== null) {
            $argumentDocs[] = "@param  {$argument['doc']}  \${$argument['name']}";
        }
    }
    if ($operation['path_params'] !== []) {
        $traits[] = 'EncodesPathParameters';
    }
    if ($operation['http_method'] !== 'GET') {
        $traits[] = 'HasIdempotencyKey';
    }

    if (isset($operation['body'])) {
        $bodyName = BODY_ARGUMENTS[$id] ?? 'payload';
        if (in_array($id, SENSITIVE_BODIES, true)) {
            $imports[] = 'SensitiveParameter';
        }
        $traits[] = $bodyName === 'payload' ? 'SendsPayload' : 'HasJsonBody';
        $interfaces[] = 'HasBody';
        $imports[] = SALOON.'Contracts\\Body\\HasBody';
        if ($bodyName !== 'payload') {
            $imports[] = SALOON.'Traits\\Body\\HasJsonBody';
            $protected[] = "    /** @return array<string, mixed> */\n    protected function defaultBody(): array\n    {\n        return \$this->{$bodyName};\n    }\n";
        }
    }

    // Each query parameter with the PHP that gives its value, or null to leave it out.
    $query = [];
    $maps = '';
    $lists = false;
    foreach ($preview ? [] : queryParameters($operation) as $parameter) {
        $allRequired = ($allRequired ?? true) && $parameter['required'];
        $lists = $lists || $parameter['type'] === 'array' && ! str_contains($parameter['value'], 'implode');
        if ($parameter['map']) {
            $maps .= "        foreach ({$parameter['value']} as \$key => \$value) {\n"
                .'            $query["'.str_replace('<key>', '{$key}', $parameter['wire'])."\"] = match (true) {\n"
                ."                is_array(\$value) => \$value,\n                is_bool(\$value) => \$value ? 'true' : 'false',\n                default => (string) \$value,\n            };\n        }\n";

            continue;
        }
        $query[$parameter['wire']] = $parameter['value'];
    }
    if (! $preview && in_array($id, TAKES_INCLUDE, true)) {
        $query['include'] = "\$this->include === [] ? null : implode(',', \$this->include)";
        $allRequired = false;
    }

    $takesKey = ! $preview && in_array($id, TAKES_IDEMPOTENCY_KEY, true);

    $path = preg_replace_callback(
        '/\{(\w+)\}/',
        fn (array $match): string => '{$this->encodePathParameter($this->'.pathId($match[1]).')}',
        $operation['path'],
    );
    $endpoint = $operation['path_params'] === [] ? "'{$path}'" : "\"{$path}\"";

    $classDoc = '';
    $answer = $operation['answer'] ?? null;
    $dto = null;
    if ($preview) {
        $dto = 'CostEnvelopeData';
        $traits[] = 'PreviewsCost';
        $twin = substr(REQUESTS[$id], (int) strrpos(REQUESTS[$id], '\\') + 1);
        $classDoc = "/**\n * The dry run of {$twin}: the same `{$operation['http_method']} {$operation['path']}`, which starts nothing.\n *\n * @implements ProducesDto<CostEnvelopeData>\n */\n";
    } elseif (isset(HAND_READ_ANSWERS[$id])) {
        $dto = answerClass($operation);
        $imports[] = SALOON.'Http\\Response';
        $traits[] = 'HydratesData';
        $classDoc = "/** @implements ProducesDto<{$dto}> */\n";
        $methods[] = "    public function createDtoFromResponse(Response \$response): {$dto}\n    {\n        return \$this->".($answer['form'] === 'whole' ? 'wholeFrom' : 'oneFrom').'($response, '.HAND_READ_ANSWERS[$id]."(...));\n    }\n";
    } elseif ($answer !== null) {
        $dto = answerClass($operation);
        $imports[] = SALOON.'Http\\Response';
        $reader = "{$dto}::fromJsonApi(...)";
        if ($answer['form'] === 'one') {
            $traits[] = 'HydratesData';
            $classDoc = "/** @implements ProducesDto<{$dto}> */\n";
            $methods[] = "    public function createDtoFromResponse(Response \$response): {$dto}\n    {\n        return \$this->oneFrom(\$response, {$reader});\n    }\n";
        } else {
            $traits[] = 'HydratesDataList';
            $classDoc = "/** @implements ProducesDto<list<{$dto}>> */\n";
            $methods[] = "    /** @return list<{$dto}> */\n    public function createDtoFromResponse(Response \$response): array\n    {\n        return \$this->listFrom(\$response, {$reader});\n    }\n";
        }
    }
    if ($dto !== null) {
        $interfaces[] = 'ProducesDto';
        $imports[] = SDK.'Http\\ProducesDto';
        $imports[] = SDK.'Data\\'.$dto;
    }

    if ($query !== [] || $maps !== '') {
        $lines = '';
        foreach ($query as $wire => $value) {
            $lines .= "            '{$wire}' => {$value},\n";
        }
        $lists = $lists || $maps !== '';
        $filtered = $allRequired
            ? "[\n{$lines}        ]"
            : "array_filter([\n{$lines}        ], static fn (".($lists ? 'string|array|null' : '?string').' $value): bool => $value !== null)';
        $protected[] = '    /** @return array<string, string'.($lists ? '|list<string>' : '')."> */\n    #[Override]\n    protected function defaultQuery(): array\n    {\n"
            .($maps === '' ? "        return {$filtered};\n" : "        \$query = {$filtered};\n{$maps}\n        return \$query;\n")
            ."    }\n";
    }
    if (in_array($id, WITHOUT_TOKEN, true)) {
        $imports[] = SALOON.'Contracts\\Authenticator';
        $imports[] = SALOON.'Http\\Auth\\NullAuthenticator';
        $properties = "    /** Sent once, never retried: a retry after a lost answer would do the work a second time. */\n    #[Override]\n    public ?int \$tries = 1;\n\n";
        $protected[] = "    /** The call needs no token, and an app's real key must not go out with it. */\n    #[Override]\n    protected function defaultAuth(): Authenticator\n    {\n        return new NullAuthenticator;\n    }\n";
    }

    foreach ($traits as $trait) {
        if ($trait !== 'HasJsonBody') {
            $imports[] = SDK.'Concerns\\'.$trait;
        }
    }
    sort($imports);
    sort($traits);
    sort($interfaces);

    $constructor = '';
    if ($arguments !== []) {
        $constructor = match (count($argumentDocs)) {
            0 => '',
            1 => "    /** {$argumentDocs[0]} */\n",
            default => "    /**\n     * ".implode("\n     * ", $argumentDocs)."\n     */\n",
        };
        $constructor .= count($arguments) === 1
            ? "    public function __construct({$arguments[0]}) {}\n\n"
            : "    public function __construct(\n        ".implode(",\n        ", $arguments).",\n    ) ".($takesKey ? "{\n        \$this->idempotencyKey = \$idempotencyKey;\n    }" : '{}')."\n\n";
    }

    array_unshift($methods, "    public function resolveEndpoint(): string\n    {\n        return {$endpoint};\n    }\n");

    return HEADER."namespace {$namespace};\n\n"
        .implode('', array_map(fn (string $import): string => "use {$import};\n", $imports))."\n"
        .$classDoc."final class {$name} extends Request".($interfaces === [] ? '' : ' implements '.implode(', ', $interfaces))."\n{\n"
        .implode('', array_map(fn (string $trait): string => "    use {$trait};\n", $traits))."\n"
        .($properties ?? '')
        ."    #[Override]\n    protected Method \$method = Method::{$operation['http_method']};\n\n"
        .$constructor
        .implode("\n", [...$methods, ...$protected])."}\n";
}

/**
 * The constructor arguments of an operation's request, in order: each with its PHP
 * type, name, default (null for none), whether it holds a credential, and its `@param`
 * line (null for none).
 *
 * @param  array<string, mixed>  $operation
 * @param  array<string, array<string, mixed>>  $schemas
 * @return list<array{type: string, name: string, default: ?string, sensitive: bool, doc: ?string, body: bool}>
 */
function requestArguments(array $operation, bool $preview, array $schemas): array
{
    $id = $operation['operation_id'];
    $argument = fn (string $type, string $name, ?string $default = null, bool $sensitive = false, ?string $doc = null, bool $body = false): array => ['type' => $type, 'name' => $name, 'default' => $default, 'sensitive' => $sensitive, 'doc' => $doc, 'body' => $body];

    $arguments = [];
    foreach ($operation['path_params'] as $parameter) {
        $arguments[] = $argument('string', pathId($parameter));
    }

    $body = $operation['body'] ?? null;
    if ($body !== null) {
        $name = BODY_ARGUMENTS[$id] ?? 'payload';
        $fields = ($body['kind'] === 'ref' ? $schemas[$body['schema']] : $body)['fields'];
        $arguments[] = $argument('array', $name, $body['required'] ? null : '[]', in_array($id, SENSITIVE_BODIES, true), arrayShape($fields, $schemas), true);
    }

    foreach ($preview ? [] : queryParameters($operation) as $parameter) {
        $arguments[] = $argument($parameter['type'], $parameter['name'], $parameter['default'], doc: $parameter['doc']);
    }
    if (! $preview && in_array($id, TAKES_INCLUDE, true)) {
        $arguments[] = $argument('array', 'include', '[]', doc: 'array<string>');
    }
    if (! $preview && in_array($id, TAKES_IDEMPOTENCY_KEY, true)) {
        $arguments[] = $argument('?string', 'idempotencyKey', 'null');
    }

    return $arguments;
}

/**
 * A description of the spec as the lines of a doc comment, at the given indent.
 */
function docLines(string $text, string $indent): string
{
    $lines = array_map(fn (string $line): string => rtrim($indent.' * '.$line), explode("\n", str_replace('*/', '* /', trim($text))));

    return implode("\n", $lines)."\n";
}

/**
 * One resource method as PHP source, with the classes it imports added to `$imports`.
 *
 * @param  array<string, mixed>  $operation
 * @param  array<string, array<string, mixed>>  $schemas
 * @param  list<string>  $imports
 */
function resourceMethod(array $operation, array $schemas, array &$imports): string
{
    $id = $operation['operation_id'];
    $key = $operation['resource'].'.'.$operation['method'];
    $class = REQUESTS[$id];
    $request = substr($class, (int) strrpos('\\'.$class, '\\'));
    $imports[] = SDK.'Requests\\'.$class;

    $declared = [];
    $passed = [];
    $tags = [];
    foreach (requestArguments($operation, false, $schemas) as $argument) {
        $name = $argument['body'] ? METHOD_BODY_ARGUMENTS[$key] ?? $argument['name'] : $argument['name'];
        // A method always takes its body: only the request lets it be left out.
        $default = $argument['body'] ? null : $argument['default'];
        if ($argument['sensitive']) {
            $imports[] = 'SensitiveParameter';
        }
        $declared[] = ($argument['sensitive'] ? '#[SensitiveParameter] ' : '').$argument['type'].' $'.$name.($default === null ? '' : ' = '.$default);
        $passed[] = '$'.$name;
        if ($argument['doc'] !== null) {
            $tags[] = "@param  {$argument['doc']}  \${$name}";
        }
    }

    $answer = $operation['answer'] ?? null;
    $new = "new {$request}".($passed === [] ? '' : '('.implode(', ', $passed).')');
    if ($answer === null) {
        $returns = 'void';
        $body = "\$this->sendForNoContent({$new});";
    } else {
        $dto = answerClass($operation);
        $imports[] = SDK.'Data\\'.$dto;
        $one = $answer['form'] === 'one' || isset(HAND_READ_ANSWERS[$id]);
        $returns = $one ? $dto : 'array';
        if (! $one) {
            $tags[] = "@return list<{$dto}>";
        }
        $body = match ($one ? 'one' : $answer['form']) {
            'one', 'list' => "return \$this->sendFor({$new});",
            'pages' => "return \$this->sendForAllPages(fn (): {$request} => {$new});",
            'cursor' => "return \$this->sendForAllCursorPages(fn (): {$request} => {$new});",
        };
    }
    $walks = match ($answer['form'] ?? null) {
        'pages', 'cursor' => "\n\nThe API pages this list; the SDK reads every page into one list.",
        default => '',
    };

    $doc = "    /**\n".docLines(rtrim($operation['summary'], '.').'.'.(trim($operation['description'] ?? '') === '' ? '' : "\n\n".trim($operation['description'])).$walks, '    ');
    if ($tags !== []) {
        $doc .= "     *\n".implode('', array_map(fn (string $tag): string => "     * {$tag}\n", $tags));
    }

    return $doc."     */\n    public function {$operation['method']}(".implode(', ', $declared)."): {$returns}\n    {\n        {$body}\n    }\n";
}

/**
 * The trait of each resource, by its class name under src/Resources.
 *
 * @param  array{operations: list<array<string, mixed>>}  $api
 * @param  array<string, array<string, mixed>>  $schemas
 * @return array<string, string>
 */
function resourceTraits(array $api, array $schemas): array
{
    $methods = [];
    $imports = [];
    foreach ($api['operations'] as $operation) {
        $resource = $operation['resource'];
        if (in_array($resource.'.'.$operation['method'], HAND_WRITTEN_METHODS, true)) {
            continue;
        }
        $imports[$resource] ??= [];
        $methods[$resource][$operation['method']] = resourceMethod($operation, $schemas, $imports[$resource]);
    }

    $files = [];
    foreach ($methods as $resource => $sources) {
        ksort($sources);
        $uses = array_unique($imports[$resource]);
        sort($uses);
        $name = ucfirst($resource).'Methods';
        $files['Generated\\'.$name] = HEADER.'namespace '.SDK."Resources\\Generated;\n\n"
            .implode('', array_map(fn (string $import): string => "use {$import};\n", $uses))."\n"
            ."/**\n * The methods of ".ucfirst($resource)."Resource that send one request and return its answer.\n *\n"
            ." * Every method throws LakeviewRequestException on a 4xx or 5xx response, and\n"
            ." * MissingFieldException when the response leaves out a field the API always sends; the\n"
            ." * request may then have succeeded on the server. A list the API pages throws\n"
            ." * ListPagingException when its pages cannot be read whole.\n */\n"
            ."trait {$name}\n{\n".implode("\n", $sources)."}\n";
    }

    return $files;
}

/**
 * The class that reads an operation's answer.
 *
 * @param  array<string, mixed>  $operation
 */
function answerClass(array $operation): string
{
    $hand = HAND_READ_ANSWERS[$operation['operation_id']] ?? null;
    if ($hand !== null) {
        return substr($hand, 0, (int) strpos($hand, '::'));
    }

    return dataClassOf($operation['answer']['model'] ?? throw new RuntimeException("generate: nothing reads the answer of {$operation['operation_id']}; name its reader in HAND_READ_ANSWERS"));
}

/** The Data class that reads a model. */
function dataClassOf(string $model): string
{
    return DATA_CLASSES[$model] ?? str_replace('Resource', 'Data', $model);
}

/**
 * One field of a Data class: its property, its PHP type, the PHPDoc type when the PHP
 * type says too little, and the PHP that reads it from `$attrs`. A named object inside
 * the field is added to `$inline` with its fields.
 *
 * @param  array<string, mixed>  $field
 * @param  array<string, array<string, mixed>>  $schemas
 * @param  array<string, list<array{string, list<array<string, mixed>>}>>  $inline
 * @return array{name: string, type: string, doc: ?string, read: string, description: ?string, wire: string}
 */
function dataField(array $field, string $class, string $path, bool $optional, array $schemas, array &$inline): array
{
    $wire = $field['name'];
    $path .= '.'.$wire;
    $nullable = $optional || ($field['nullable'] ?? false) || ! $field['required'];
    if ($field['kind'] === 'ref') {
        $field = [...$schemas[$field['schema']], 'description' => $field['description'] ?? null];
    }
    $named = INLINE_DATA[$path] ?? INLINE_DATA[substr($path, (int) strpos($path, '.') + 1)] ?? null;
    $items = $field['items'] ?? ['kind' => 'mixed'];
    $read = fn (string $method): string => "\$attrs->{$method}('{$wire}')";
    $scalars = ['string' => 'string', 'integer' => 'int', 'number' => 'float', 'boolean' => 'bool'];
    $kind = $field['kind'];

    if (isset($scalars[$kind])) {
        [$type, $doc] = [$scalars[$kind], null];
        $code = $read($nullable ? 'nullable'.ucfirst($type) : $type);
    } elseif ($kind === 'object' && $named !== null) {
        $inline[$named][] = [$path, $field['fields']];
        [$type, $doc] = [$named, null];
        $code = $nullable ? "\$attrs->nullableInto('{$wire}', {$named}::fromArray(...))" : "{$named}::fromArray({$read('array')})";
    } elseif ($kind === 'array' && $items['kind'] === 'object' && $named !== null) {
        $inline[$named][] = [$path, $items['fields']];
        [$type, $doc] = ['array', "list<{$named}>"];
        $code = "array_map({$named}::fromArray(...), array_values({$read('array')}))";
    } elseif ($kind === 'array' && $items['kind'] === 'string') {
        [$type, $doc] = ['array', 'list<string>'];
        $code = $read('stringList');
    } elseif ($kind === 'array') {
        [$type, $doc] = ['array', phpDocType([...$field, 'nullable' => false], $schemas)];
        $code = $nullable ? $read('nullableArray') : "array_values({$read('array')})";
    } elseif ($kind === 'object' || $kind === 'map') {
        // An object with no name in INLINE_DATA is one whose fields vary, so none is promised.
        [$type, $doc] = ['array', $kind === 'object' ? 'array<string, mixed>' : phpDocType([...$field, 'nullable' => false], $schemas)];
        $code = $read($nullable ? 'nullableArray' : 'array');
    } else {
        [$type, $doc, $nullable] = ['mixed', null, false];
        $code = $read('raw');
    }
    if ($nullable && str_starts_with($code, 'array_map(') || $nullable && str_contains($code, 'stringList')) {
        throw new RuntimeException("generate: no rule for the nullable list {$path}");
    }

    return [
        'name' => PROPERTY_NAMES[$class.'.'.$wire] ?? camel($wire),
        'type' => ($nullable ? '?' : '').$type,
        'doc' => $doc === null ? null : ($nullable ? '?' : '').$doc,
        'read' => $code,
        'description' => isset($field['description']) ? trim((string) preg_replace('/\s+/', ' ', $field['description'])) : null,
        'wire' => $wire,
    ];
}

/**
 * One Data class as PHP source. A model's class has the resource `id` first and reads
 * with `fromJsonApi()`; the class of an object inside a model reads with `fromArray()`.
 * A model's relationships come after its attributes, then the fields of the resource's own
 * `meta`, and the answer's `meta` last.
 *
 * @param  list<array{name: string, type: string, doc: ?string, read: string, description: ?string, wire: string}>  $properties
 * @param  list<array{name: string, many: bool, type: string, description?: string}>  $relationships
 * @param  array<string, string>  $types  The Data class of each JSON:API type.
 * @param  list<array{name: string, type: string, doc: ?string, read: string, description: ?string, wire: string}>  $ownMeta  The fields of the `meta` inside the resource, read from `$own`.
 */
function dataClass(string $class, array $properties, bool $model, array $relationships = [], bool $meta = false, array $types = [], array $ownMeta = []): string
{
    if ($model) {
        array_unshift($properties, ['name' => 'id', 'type' => 'string', 'doc' => null, 'read' => '$attrs->id()', 'description' => null, 'wire' => 'id']);
    }
    foreach ($relationships as $relationship) {
        $related = $types[$relationship['type']] ?? throw new RuntimeException("generate: no Data class reads the `{$relationship['type']}` that {$class} is related to");
        $related = $related === $class ? 'self' : $related;
        $properties[] = [
            'name' => camel($relationship['name']),
            'type' => $relationship['many'] ? '?array' : '?'.$related,
            'doc' => $relationship['many'] ? '?list<'.($related === 'self' ? $class : $related).'>' : null,
            'read' => '$related?->'.($relationship['many'] ? 'many' : 'one')."('{$relationship['name']}', {$related}::fromJsonApi(...))",
            'description' => trim(($relationship['description'] ?? '').' Null unless the request asked for it with `include`.'),
            'wire' => $relationship['name'],
        ];
    }
    $properties = [...$properties, ...$ownMeta];
    if ($meta) {
        $properties[] = ['name' => 'meta', 'type' => '?array', 'doc' => '?array<string, mixed>', 'read' => '$meta', 'description' => "The answer's top-level `meta`. Null when the answer has none.", 'wire' => 'meta'];
    }
    if (count(array_unique(array_column($properties, 'name'))) !== count($properties)) {
        throw new RuntimeException("generate: two fields of {$class} have the same property name");
    }

    $docs = [];
    $arguments = [];
    $reads = [];
    $sensitive = false;
    foreach ($properties as $property) {
        if ($property['doc'] !== null || $property['description'] !== null) {
            $docs[] = rtrim('@param  '.($property['doc'] ?? $property['type']).'  $'.$property['name'].'  '.$property['description']);
        }
        $secret = $property['wire'] !== 'id' && in_array($property['wire'], SENSITIVE_FIELDS[$class] ?? [], true);
        $sensitive = $sensitive || $secret;
        $arguments[] = ($secret ? '#[SensitiveParameter] ' : '').'public '.$property['type'].' $'.$property['name'];
        $reads[] = $property['name'].': '.$property['read'];
    }
    if (str_contains(implode('', $docs), '*/')) {
        throw new RuntimeException("generate: a description of {$class} would end its comment");
    }

    $constructorDoc = match (count($docs)) {
        0 => '',
        1 => "    /** {$docs[0]} */\n",
        default => "    /**\n     * ".implode("\n     * ", $docs)."\n     */\n",
    };

    $takesIncluded = $relationships !== [] || $meta;
    $signature = match (true) {
        ! $model => "    /** @param  array<array-key, mixed>  \$data */\n    public static function fromArray(array \$data): self\n",
        ! $takesIncluded => "    /** @param  array<string, mixed>  \$data */\n    public static function fromJsonApi(array \$data): self\n",
        default => "    /**\n     * @param  array<string, mixed>  \$data\n     * @param  ?array<int, array<string, mixed>>  \$included  The answer's `included`, where it has one.\n"
            .($meta ? "     * @param  ?array<string, mixed>  \$meta  The answer's top-level `meta`, where it has one.\n" : '')
            ."     */\n    public static function fromJsonApi(array \$data, ?array \$included = null".($meta ? ', '.(in_array('meta', SENSITIVE_FIELDS[$class] ?? [], true) ? '#[SensitiveParameter] ' : '').'?array $meta = null' : '')."): self\n",
    };

    return HEADER.'namespace '.SDK."Data;\n\n"
        .($sensitive ? "use SensitiveParameter;\n\n" : '')
        ."final readonly class {$class}\n{\n    use SerializesToArray;\n\n"
        .$constructorDoc
        ."    public function __construct(\n        ".implode(",\n        ", $arguments).",\n    ) {}\n\n"
        .$signature."    {\n"
        .'        $attrs = '.($model ? 'WireAttributes::ofResource($data)' : 'new WireAttributes($data)').";\n"
        .($relationships === [] ? '' : "        \$related = \$included === null ? null : new RelatedResources(\$data, \$included);\n")
        .($ownMeta === [] ? '' : "        \$own = new WireAttributes((array) (\$data['meta'] ?? []));\n")
        ."\n        return new self(\n            ".implode(",\n            ", $reads).",\n        );\n    }\n}\n";
}

/**
 * Every Data class of a model: one for each model an operation answers with or a
 * relationship names, and one for each object INLINE_DATA names.
 *
 * @param  array{resource_types: list<array{type: string, schema: string}>, schemas: list<array<string, mixed>>, operations: list<array<string, mixed>>}  $api
 * @param  array<string, array<string, mixed>>  $schemas
 * @return array<string, string>
 */
function dataClasses(array $api, array $schemas): array
{
    $attributes = fn (string $model): array => array_column($schemas[$model]['fields'], null, 'name')['attributes']['fields'];
    $types = array_map(dataClassOf(...), array_column($api['resource_types'], 'schema', 'type'));
    $schemaOfType = array_column($api['resource_types'], 'schema', 'type');

    // The models of each class, and whether an answer with one of them has a `meta`.
    $models = [];
    $meta = [];
    foreach ($api['operations'] as $operation) {
        $answer = $operation['answer'] ?? [];
        if (isset($answer['model'], $schemas[$answer['model']]['resource'])) {
            $class = dataClassOf($answer['model']);
            $models[$class][$answer['model']] = true;
            $meta[$class] = ($meta[$class] ?? false) || $answer['form'] === 'one' && in_array('meta', array_column($answer['fields'], 'name'), true);
        }
    }
    for ($queue = array_merge(...array_values(array_map(array_keys(...), $models))); $queue !== [];) {
        foreach ($schemas[array_shift($queue)]['resource']['relationships'] as $relationship) {
            $model = $schemaOfType[$relationship['type']] ?? null;
            if ($model !== null && ! isset($models[dataClassOf($model)][$model])) {
                $models[dataClassOf($model)][$model] = true;
                $queue[] = $model;
            }
        }
    }

    $files = [];
    $inline = [];
    foreach ($models as $class => $ofClass) {
        $ofClass = array_keys($ofClass);
        usort($ofClass, fn (string $a, string $b): int => count($attributes($b)) <=> count($attributes($a)));
        // A field that not every model of the class sends is read as one that can be left out.
        $sentByAll = array_intersect(...array_map(fn (string $model): array => array_column($attributes($model), 'name'), [...$ofClass, $ofClass[0]]));
        $properties = [];
        $relationships = [];
        $ownMeta = [];
        foreach ($ofClass as $model) {
            // The resource's own `meta`, beside its attributes. A field is promised only when
            // the spec requires both the `meta` and the field.
            $own = array_column($schemas[$model]['fields'], null, 'name')['meta'] ?? null;
            if ($own !== null && count($ofClass) > 1) {
                throw new RuntimeException("generate: no rule for a `meta` inside a resource that {$class} reads from more than one model");
            }
            foreach ($own['fields'] ?? [] as $field) {
                $property = dataField($field, $class, $model.'.meta', ! $own['required'], $schemas, $inline);
                $ownMeta[] = [...$property, 'read' => str_replace('$attrs->', '$own->', $property['read'])];
            }
            foreach ($attributes($model) as $field) {
                $property = dataField($field, $class, $model, ! in_array($field['name'], $sentByAll, true), $schemas, $inline);
                $known = $properties[$field['name']] ?? $property;
                if ([$known['type'], $known['doc'], $known['read']] !== [$property['type'], $property['doc'], $property['read']]) {
                    throw new RuntimeException("generate: `{$field['name']}` is not the same in every model {$class} reads");
                }
                $properties[$field['name']] = $known;
            }
            foreach ($schemas[$model]['resource']['relationships'] as $relationship) {
                $relationships[$relationship['name']] = $relationship;
            }
        }
        $files[$class] = dataClass($class, array_values($properties), true, array_values($relationships), $meta[$class] ?? false, $types, $ownMeta);
    }

    $used = [];
    while ($inline !== []) {
        $class = array_key_first($inline);
        $places = $inline[$class];
        unset($inline[$class]);
        foreach ($places as [$path, $fields]) {
            $used[] = $path;
            $properties = [];
            foreach ($fields as $field) {
                $properties[] = dataField($field, $class, $path, false, $schemas, $inline);
            }
            $content = dataClass($class, $properties, false);
            // The same object can be described in other words from one model to the next.
            $shape = fn (string $source): string => (string) preg_replace('/(  \$\w+)  .*$/m', '$1', $source);
            if ($shape($files[$class] ??= $content) !== $shape($content)) {
                throw new RuntimeException("generate: {$path} is not the same object as the others named {$class}");
            }
        }
    }
    foreach (array_keys(INLINE_DATA) as $key) {
        if (array_filter($used, fn (string $path): bool => $path === $key || str_ends_with($path, '.'.$key) && ! str_contains($key, '.')) === []) {
            throw new RuntimeException("generate: INLINE_DATA names {$key}, which api.json does not have");
        }
    }

    return $files;
}

$root = dirname(__DIR__);
/** @var array{schemas: list<array<string, mixed>>, operations: list<array<string, mixed>>} $api */
$api = json_decode((string) file_get_contents($root.'/api.json'), true, flags: JSON_THROW_ON_ERROR);
$schemas = array_column($api['schemas'], null, 'name');

$files = [];
foreach ($api['operations'] as $operation) {
    $id = $operation['operation_id'];
    $class = REQUESTS[$id] ?? throw new RuntimeException("generate: {$id} has no class in REQUESTS");
    if ($operation['dry_run'] !== isset(PREVIEWS[$id])) {
        throw new RuntimeException("generate: PREVIEWS and the dry runs of api.json disagree on {$id}");
    }
    if (in_array($id, HAND_WRITTEN, true)) {
        continue;
    }
    $files[$class] = requestClass($operation, $class, false, $schemas);
    if (isset(PREVIEWS[$id])) {
        $files[PREVIEWS[$id]] = requestClass($operation, PREVIEWS[$id], true, $schemas);
    }
}

$written = ['src/Requests/' => $files, 'src/Data/' => dataClasses($api, $schemas), 'src/Resources/' => resourceTraits($api, $schemas)];

$check = in_array('--check', $argv, true);
$stale = false;
$targets = [];
foreach ($written as $directory => $classes) {
    foreach ($classes as $class => $content) {
        $target = $root.'/'.$directory.str_replace('\\', '/', $class).'.php';
        $targets[$target] = true;
        if (! $check) {
            if (! is_dir(dirname($target))) {
                mkdir(dirname($target));
            }
            file_put_contents($target, $content);
        } elseif (! is_file($target) || file_get_contents($target) !== $content) {
            fwrite(STDERR, "generate: {$class} is not what api.json produces; run php scripts/generate.php\n");
            $stale = true;
        }
    }
}

// A file with the generated header that api.json does not produce is deleted, or named by --check.
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/src', FilesystemIterator::SKIP_DOTS)) as $file) {
    $path = (string) $file;
    if (isset($targets[$path]) || ! str_ends_with($path, '.php') || ! str_starts_with((string) file_get_contents($path), HEADER)) {
        continue;
    }
    if ($check) {
        fwrite(STDERR, 'generate: '.substr($path, strlen($root) + 1)." is a generated file api.json no longer produces; run php scripts/generate.php\n");
        $stale = true;
    } else {
        unlink($path);
    }
}

if ($stale) {
    exit(1);
}
if (! $check) {
    echo 'generate: '.count($written['src/Requests/']).' request classes, '.count($written['src/Data/']).' data classes, '.count($written['src/Resources/'])." resource traits\n";
}
