---
name: lakeview-sdk
description: 'ACTIVATE when working with the Lakeview PHP SDK. Use when a task says to use the Lakeview SDK, upload a video through the SDK, call the Lakeview API from PHP, poll a Lakeview Operation, preview upload cost, verify a Lakeview webhook, or reference the `Lakeview` facade, `LakeviewConnector`, `Lakeview\Sdk\`, or `lakeview-sdk` config. Covers the facade entry points, typed DTOs, the upload orchestrator, Operation::wait() polling, the typed exception hierarchy with agent-grade error members, cost dry-run wrappers, the lakeview.webhook middleware, and idempotency key auto-generation. Do NOT activate for raw /api/v1 HTTP work without the SDK — use the lakeview-api skill for that.'
license: MIT
metadata:
  author: withlakeview
---

# Lakeview PHP SDK

The SDK wraps the Lakeview `/api/v1` surface in a typed Laravel-first client. Callers hand it a file path or an ID and receive typed DTOs — no raw HTTP, no manual header construction. All examples below use the `Lakeview` facade; an injected `Lakeview\Sdk\Lakeview` instance is equivalent.

## Installation and configuration

Publish the config:

```bash
php artisan vendor:publish --tag=lakeview-sdk-config
```

Set environment variables in `.env`:

```env
LAKEVIEW_SDK_BASE_URL=https://withlakeview.com/api/v1
LAKEVIEW_SDK_TOKEN=your-sanctum-token
LAKEVIEW_SDK_WEBHOOK_SECRET=your-webhook-signing-secret
```

`config/lakeview-sdk.php` maps those vars to `base_url`, `token`, and `webhook.secret`. The service provider binds `Lakeview\Sdk\Lakeview` as a singleton and registers the `lakeview.webhook` middleware alias automatically.

No token yet? `php artisan lakeview:test-account` gets a key for a 12-hour test account and writes it to `.env` as `LAKEVIEW_SDK_TOKEN` (`--force` replaces one that is set). Its Videos carry a TEST mark and play only in embeds on localhost. It prints the claim link: the person you work for opens it to keep the account as a Free Team, Videos included; otherwise it is deleted with its Videos after 12 hours. In code, `Lakeview::testAccounts()->create()` returns a `TestAccountData` with `token`, `expiresAt` and `claimUrl`.

## Facade entry points

Every resource grouping is reached through the `Lakeview` facade (or the injected `Lakeview\Sdk\Lakeview` instance). The facade proxies to the bound singleton, so no connector construction is needed by callers.

```php
use Lakeview\Sdk\Facades\Lakeview;

Lakeview::videos()           // VideosResource
Lakeview::uploads()          // UploadsResource
Lakeview::operations()       // OperationsResource
Lakeview::exports()          // ExportsResource
Lakeview::liveStreams()       // LiveStreamsResource
Lakeview::liveEvents()       // LiveEventsResource
Lakeview::screenings()       // ScreeningsResource
Lakeview::webhookEndpoints() // WebhookEndpointsResource
Lakeview::team()             // TeamResource
Lakeview::apiTokens()        // ApiTokensResource
Lakeview::assets()           // AssetsResource
Lakeview::audioTracks()      // AudioTracksResource
Lakeview::renditions()       // RenditionsResource
Lakeview::imports()          // ImportsResource
Lakeview::folders()          // FoldersResource
Lakeview::search()           // SearchResource
Lakeview::stats()            // StatsResource
Lakeview::fieldSchemas()     // FieldSchemasResource
Lakeview::capabilities()     // CapabilitiesResource
Lakeview::testAccounts()     // TestAccountsResource
Lakeview::connector()        // LakeviewConnector (raw Saloon connector)
```

## Typed DTOs

Every response shape is a typed DTO. Most nested objects and list items are DTOs of their own (`LiveBridgeData`, `UsageMeterData`, `CaptionData`, ...); `SearchResultData::$items`, `OperationData::$result`, `OperationProgressData::$stages`, `LiveStreamData::$restreamDestinations` and `WebhookDeadLetterData::$errorHistory` stay arrays. A Data class has the fields the API spec gives its model, under the same names in camelCase. A related resource (`VideoData::$renditions`, `$assets`, `$audioTracks`, `$latestProcessingJob`, `$folder`; `FolderData::$parent`, `$subfolders`, `$videos`) is null unless the request asked for it with `include`. What an answer carries beside its model is in `$meta`, an array with the API's own keys. The relevant classes live under `Lakeview\Sdk\Data\`:

- `VideoData` — a single Video resource. `availableActions` lists the actions the Video can take now, each named by the `id` of a capability.
- `RenditionData` — an encoded Rendition.
- `AssetData` — a human-authored or derived Asset attached to a Video.
- `OperationData` — an async Operation handle (`status`, `statusReason`, `progress?->percentage`, `progress?->stages`, `result`, `error?->class`, `error?->reason`, `pollAfterSeconds`). `status` is a string; `OperationStatus::of($operation)` gives the enum, with `isTerminal()`. An export's Operation also carries `teamId`, `createdBy`, and `rollup->videos` and `rollup->objects` (how many Videos and stored files it holds; 0 until it has been built).
- `UploadSessionData` — a multipart Upload Session.
- `LiveEventData` — a Live Event (a webinar): `source`, `state`, `scheduledStartAt`, `timezone`, `pageUrl`, `liveStreamId`, `replayVideoId`. Only the answer to creating an `encoder` event carries `meta['ingest']` (`server_url`, `stream_key`).
- `LiveEventRegistrationData` — one person signed up for a Live Event, with their attendance (`attended`, `firstJoinedAt`, `minutesWatched`). Only the answer to `createRegistration()` carries `joinUrl`.
- `StudioGuestLinkData` — the link a guest opens to join a Studio event backstage: `url`, `expiresAt`.
- `UploadResult` — the outcome of `uploads()->start()` or `resume()`: carries the `UploadSessionData` and, when not paused, the finalized `VideoData`.
- `CreatedByData` — the Maker of a resource: `type` (`user` for a person, `api_key` for an API Token) and `id`. Videos, folders, upload sessions, live streams, imports, tags, watch links, public links and folder share links carry it as `createdBy`, next to `teamId` (the Team they belong to, always set). `createdBy` is null once the Maker has been deleted.
- `CostEnvelopeData` — the cost/quota verdict from a dry-run preview.
- `PlaybackData` — the playback handle (playlist URL, token, caption tracks).
- `LiveHostPreviewGrantData` — from `liveStreams()->hostPreviewGrant($id)`, for the host's own preview: `grant`, `exp`, `passUrl`. The host's browser page POSTs `{"token": grant}` to `passUrl` for a live pass that takes no realtime seat. A grant works once, for 120 seconds, and only from a page on one of the stream's allowed sites, so get a new one for each swap.
- List methods (`videos()->renditions()`, `assets()->forVideo()`, `liveStreams()->list()`, `apiTokens()->list()`, `webhookEndpoints()->list()`, `folders()->list()`, `folders()->topLevel()`, `folders()->inside()`, `videos()->list()`, `deadLetters()`, `deliveryAttempts()`) return a plain `list<T>` of these DTOs. The server pages `liveStreams()->list()` and the last six, and the SDK fetches every page for you. `stats()->viewers()`, `stats()->dailyRows()` and `stats()->liveRows()` are cursor-paged, and the SDK walks every cursor page too. A page that leaves out `meta.last_page`, `meta.total` or `meta.next_cursor` throws `MissingFieldException`, and the call returns nothing, rather than a list that may be cut short. An empty or repeated `meta.next_cursor`, or a page with no items before `meta.last_page`, throws `ListPagingException` (a `LakeviewRequestException`, `retryable` false) rather than ask for pages without end. The page-numbered lists are read by position: when `meta.total` drops between pages (a deleted item would hide a later one) the SDK reads the list again from page 1, up to three reads in all, and if the total still drops on the third throws `ListPagingException` with `retryable` true. The connector does not retry that exception; call the list again. A page-numbered list that grows is not read again: an item it repeats appears once, where and as it was last read, and one that grows past twice page 1's `last_page` throws the same retryable exception. Items added and deleted between the same two pages can leave `meta.total` level or higher, and a reorder between pages (a renamed folder) leaves it level; either can then hide an item or put one out of the server's order without an error. The cursor-paged lists have no such gap.
- `WatchLinkData` and `FolderShareLinkData` — a link that lets anyone watch a video, or every video under a folder, without signing in. `url` is set only on the create response; store it then.
- `LiveStreamData`, `ImportData`, `SearchResultData`, `WebhookEndpointData`, and others follow the same pattern.

DTOs are read-only value objects. All properties are `public readonly`.

## Upload orchestration

`Lakeview::uploads()` drives the three-stage multipart flow (create session → PUT parts to storage → finalize) end to end. The caller hands it a file path and receives a finished `UploadResult`. No manual presigned URL handling or ETag collection is required.

### Start a new upload

```php
use Lakeview\Sdk\Data\UploadResult;
use Lakeview\Sdk\Data\UploadProgress;
use Lakeview\Sdk\Facades\Lakeview;

$result = Lakeview::uploads()->start(
    filePath: '/path/to/video.mp4',
    onProgress: function (UploadProgress $progress): void {
        // $progress->bytesUploaded, ->totalBytes, ->partsCompleted, ->totalParts
    },
    sourceMetadata: ['duration_seconds' => 612, 'resolution_width' => 1920, 'resolution_height' => 1080],
    folderId: null,          // optional string
    contentType: null,       // derived from extension when null
);

// $result->session is UploadSessionData, $result->video is VideoData, or null when paused
$video = $result->video; // $result->isComplete() is false when paused
```

Supported content types auto-detected from extension: `video/mp4`, `video/webm`, `video/quicktime` (`.mov`/`.qt`), `video/x-matroska` (`.mkv`), `video/mp2t` (`.ts`). Pass an explicit `$contentType` for any other extension.

### Resume an interrupted upload

When the progress callback returns `false`, `start()` pauses after the current part and returns `$result->video === null` (`$result->isComplete()` is false). Resume it later:

```php
$result = Lakeview::uploads()->resume(
    uploadSessionId: $result->session->id,
    filePath: '/path/to/video.mp4',
    onProgress: $onProgress,
    sourceMetadata: [],
);
```

### Cancel an upload session

```php
$session = Lakeview::uploads()->cancel($uploadSessionId); // UploadSessionData
```

### Fetch an upload session

```php
$session = Lakeview::uploads()->get($uploadSessionId); // UploadSessionData
```

## Cost dry-run (preview before uploading)

Call `uploads()->preview()` to get the `CostEnvelopeData` the real start would produce, with no session created and no bytes transferred. Check the quota gate before starting a large upload:

```php
use Lakeview\Sdk\Data\CostEnvelopeData;

$envelope = Lakeview::uploads()->preview('/path/to/video.mp4'); // CostEnvelopeData

// $envelope->verdict  — 'allowed', 'allowed_with_overage', or 'denied'
// $envelope->wouldIncurOverage — bool
// $envelope->reason   — string|null; set when denied
// $envelope->meters   — list<CostMeterData> with per-meter quantity breakdown
```

Fail fast on `$envelope->verdict === 'denied'` rather than uploading the bytes and hitting the quota wall mid-transfer.

## Operation polling

Async mutations (video reprocess, replace source, retry failed) return an `OperationData` rather than blocking. Use the `OperationsResource` to drive the handle to a terminal state. URL imports are the exception: they return an `ImportData`, not an `OperationData`, and are polled through `imports()->get()` (see the table below).

### Shortcut: block until terminal

```php
use Lakeview\Sdk\Data\OperationData;
use Lakeview\Sdk\Exceptions\OperationFailedException;
use Lakeview\Sdk\Exceptions\OperationTimedOutException;

$operationData = Lakeview::videos()->reprocess($videoId); // OperationData (initial snapshot)

// Block until the operation reaches a terminal status.
$terminal = Lakeview::operations()->wait($operationData->id); // OperationData (terminal snapshot)
```

`wait()` polls `GET /api/v1/operations/{id}`, honors `poll_after_seconds` from each response, and throws `OperationFailedException` on `failed`/`cancelled` or `OperationTimedOutException` after 600 polls by default.

### Handle: manual control

```php
$handle = Lakeview::operations()->track($operationData->id); // Operation handle; sends nothing until refresh() or wait()

$terminal = $handle->wait(maxPolls: 100); // OperationData; a maxPolls below 1 throws InvalidArgumentException before anything is sent
// or
$snapshot = $handle->refresh();           // OperationData (single poll)
$snapshot = $handle->latest();            // OperationData|null (last seen)
```

### Cancel a running operation

```php
$cancelled = Lakeview::operations()->cancel($operationId); // OperationData
```

### Async mutations by resource

| Call | Returns |
|------|---------|
| `Lakeview::videos()->reprocess($id)` | `OperationData` |
| `Lakeview::videos()->retryFailed($id)` | `OperationData` |
| `Lakeview::videos()->replaceSource($id, $uploadSessionId, $parts)` | `OperationData` |
| `Lakeview::imports()->createFromUrl($url)` | `ImportData` (poll via `imports()->get($importId)`, not `operations()->wait()`); `videoIds` lists the Videos it has put in your library, `failures` is `list<ImportFailureData>` (`reason`, `count`) |
| `Lakeview::imports()->retry($importId)` | `ImportData`: fetches the failed files of a finished Import again; poll it the same way |
| `Lakeview::exports()->library(...)` | export outcome after polling |

## Typed exception hierarchy

Every failed `/api/v1` response is mapped to a typed exception in `Lakeview\Sdk\Exceptions\`. The base is `LakeviewRequestException` (extends Saloon's `RequestException`, so `getResponse()` still works).

Resource methods throw the typed exception.

**Agent-grade members on every exception:**

| Property | Type | Description |
|----------|------|-------------|
| `$errorCode` | `string` | Stable machine key, e.g. `rate_limited`. |
| `$category` | `?string` | The server's `meta.category` (today `invalid_request`, `authentication`, `authorization`, `rate_limit`, `quota`, `provider` or `server`); the class's own category when the body has none. |
| `$title` | `?string` | Stable human title for the code. |
| `$detail` | `?string` | Instance-specific detail the server supplied. |
| `$remediation` | `?string` | Actionable next step in plain words. |
| `$retryable` | `bool` | The server's `meta.retryable`: whether the same request can succeed later. Without it, true only for a 429 or a 5xx. |
| `$retryAfterSeconds` | `?int` | Minimum wait the server requests before the next attempt. |
| `$docsUrl` | `?string` | Documentation URL for the code. |
| `$traceId` | `?string` | The id to quote to Lakeview support: the `X-Trace-Id` Lakeview answered with, or the one the request was sent with. The message of an API error ends with `(trace id <id>)`. |
| `$cost` | `?CostEnvelopeData` | The cost estimate the server sends with a denial, e.g. `OverageBudgetExceededException`, `FeatureNotOnPlanException` or `ProviderBudgetExhaustedException`: `$cost->estimatedCost`, `$cost->meters`, `$cost->wouldCrossBudget`. Null when the response carries none. |

**Full typed exception list** (one per API error code):

`ValidationFailedException`, `UnauthenticatedException`, `ForbiddenException`, `MissingAbilityException`, `TeamBlockedException`, `ResourceNotFoundException`, `MethodNotAllowedException`, `RateLimitedException`, `StorageQuotaExceededException`, `FeatureNotOnPlanException`, `AllowanceExceededException`, `OverageBudgetExceededException`, `ProviderBudgetExhaustedException`, `IdempotencyKeyReusedException`, `IdempotencyConflictInFlightException`, `LiveCapacityUnavailableException`, `LiveAllowanceExhaustedException`, `LiveConcurrencyLimitReachedException`, `LiveDisabledException`, `LiveBridgeDispatchFailedException`, `LiveStreamStateConflictException`, `ServiceUnavailableException`, `ServerErrorException`, `ConflictException`, `RequestRejectedException`. A `ConflictException` is a 409 with no more specific code, and a `RequestRejectedException` is a 415 or a 419. A `TeamBlockedException` is a 403 for a Team that Lakeview staff blocked: every call is refused until staff unblock it. An unrecognized code yields `UnknownApiException`.

A successful response that leaves out a field the API always sends throws `MissingFieldException` (a `LakeviewRequestException`; `field` names the field, `retryable` is false) instead of reading it as `''`, `0` or `false`. The request may have succeeded on the server, so read the resource again before repeating a write. A DTO you build yourself with `fromJsonApi()` or `fromArray()` (from a webhook payload, say) throws `MissingWireFieldException` instead, as it has no response.

Non-retryable errors surface immediately. Retryable errors (`$retryable === true`) are retried automatically by the connector up to 3 times with backoff; only the final failure after all attempts raises the exception. A retryable `ListPagingException` is the exception: the connector retries HTTP responses only, so call the list again yourself.

## Webhook signature verification

The SDK ships the `VerifyWebhookSignature` middleware to authenticate inbound Lakeview webhooks without hand-rolling HMAC validation. It is registered as the `lakeview.webhook` alias automatically by the service provider.

Add it to any route that receives Lakeview webhook deliveries:

```php
Route::post('/webhooks/lakeview', LakeviewWebhookController::class)
    ->middleware('lakeview.webhook');
```

Configure the signing secret in `.env`:

```env
LAKEVIEW_SDK_WEBHOOK_SECRET=your-endpoint-signing-secret
```

The middleware reads the secret at verify time (not boot time). `webhook.secret` also accepts a list: during a rotation set it to `['new', 'old']`, because deliveries queued before the rotation still carry the old signature, and remove the old secret once those retries drain. A missing secret, missing `Signature` header, or digest mismatch returns 403.

The verification algorithm: `hash_hmac('sha256', rawBody, secret)` compared to the `Signature` header with `hash_equals` (constant-time). Never re-parse or re-serialize the body before hashing — the raw bytes must be used.

## Idempotency

Every mutating request the SDK sends carries an auto-generated `Idempotency-Key` header. The caller does not need to supply one; `liveStreams()->reserve($payload, idempotencyKey: $key)` takes a stable key of your own, for a retry that comes from a new call rather than from the connector. When the connector retries a transient failure, it resends the original request instance — which carries the same key that was minted on the first attempt — so the server deduplicates the retry against the original within the 24-hour replay window instead of performing the mutation twice.

The three outcomes when the server receives a key (section 2 of the API contract apply here, but the SDK handles them automatically):

- Same key, same request, already completed: the stored response replays verbatim.
- Same key, still in flight: `IdempotencyConflictInFlightException` (retryable). The connector backs off and retries.
- Same key, different request: `IdempotencyKeyReusedException` (non-retryable, surfaces immediately).

## Trace Id

Every request the SDK sends to the API carries an `X-Trace-Id` header, so a call can be followed from the caller's logs into Lakeview's. The value comes from `trace_id` in Laravel Context. Lakeview only keeps a trace id that is a ULID, so set one:

```php
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

Context::add('trace_id', (string) Str::ulid()); // every Lakeview call from here on sends this id
```

When Context has no `trace_id`, or holds null, an empty string, a string of only whitespace (Unicode spaces such as a non-breaking space included), or anything that is not a string, the SDK mints a ULID and writes it into Context before sending, so the caller's own log lines carry the same id. When Context holds a string that is not a ULID (an id in the app's own format, or a ULID with spaces around it), the call still works: the SDK sends a fresh ULID for that request and leaves Context as it is. Read the id that was used from `$exception->traceId` when a call fails. Context is read as each request goes out, so changing `trace_id` mid-process changes the id on the next call. A retried request resends the same id. Requests to presigned storage URLs carry no trace id.

Every API request also names the SDK in `User-Agent`, as `lakeview-php-sdk/<installed version>`.

## Ids

An id that is empty, `.` or `..` throws `InvalidArgumentException` before anything is sent: a server or proxy would read it as another path. Any other id is percent-encoded into the path, so an id from untrusted input cannot reach another endpoint.

## Videos resource (quick reference)

```php
$videos    = Lakeview::videos()->list();             // list<VideoData>, every video, newest first (all pages)
$videos    = Lakeview::videos()->list(null);         // videos not in any folder
$videos    = Lakeview::videos()->list(7);            // videos directly inside folder 7 (a FolderData id string works too)
$videos    = Lakeview::videos()->list(tags: ['onboarding', 'product-demo']); // only videos with every one of these tags; combines with a folder
$videos    = Lakeview::videos()->list(customFields: ['partner' => 'Acme', 'speakers' => ['Ann', 'Bo']]); // only videos whose custom fields hold these values; a list is for a field that takes several
$videos    = Lakeview::videos()->list(customFieldsMissing: ['partner']); // only videos with no value for these field keys
$videos    = Lakeview::videos()->list(notMatchingFields: true);            // only videos with a value that does not match its field schema
$page      = Lakeview::videos()->page(page: 2, folderId: 7, search: 'webinar', readyOnly: true, origin: 'live'); // VideoPageData: one page (videos, page, lastPage, total, readyTotal) for a picker; each VideoData has thumbnailUrl (null until there is one; the link stops working after an hour)
$uploads   = Lakeview::videos()->page(folderId: 7, includeSubfolders: true, origin: ['uploaded', 'imported']); // folder 7 and every folder inside it; several origins at once (uploads and imports: every video that is not a webinar recording)
$video     = Lakeview::videos()->get($id, include: ['renditions', 'assets']); // VideoData
$renditions = Lakeview::videos()->renditions($id);  // list<RenditionData>
$tags      = Lakeview::videos()->tags();             // list<TagData> (name, teamId, createdBy), every tag in use, sorted by name
$tag       = Lakeview::videos()->renameTag($tagId, 'Product demo'); // TagData with the saved name
Lakeview::videos()->deleteTag($tagId);               // removes it from all Videos
$video     = Lakeview::videos()->create(['title' => 'Demo', 'tags' => ['marketing']]); // $video->tags is list<string>, cleaned: 'Product Demo' becomes 'product-demo'
$video     = Lakeview::videos()->update($id, ['title' => 'Updated', 'tags' => []]);
$video     = Lakeview::videos()->create(['title' => 'Demo', 'field_schema_id' => '12', 'custom_fields' => ['partner' => 'Acme']]); // without field_schema_id, your Team's default schema; field_schema_id needs custom_fields with it
$video     = Lakeview::videos()->update($id, ['title' => 'Demo', 'tags' => [], 'custom_fields' => ['partner' => 'Acme']]); // replaces every custom field value
$schemas   = Lakeview::fieldSchemas()->list();       // list<FieldSchemaData>: id, teamId, name, isDefault, fields (list<SchemaFieldData>: key, label, type, required, multiple, choices)
            Lakeview::videos()->delete($id);           // void; 204
$video     = Lakeview::videos()->archive($id);         // VideoData (synchronous)
$operation = Lakeview::videos()->reprocess($id);       // OperationData
$cost      = Lakeview::videos()->previewReprocess($id); // CostEnvelopeData: what reprocess() would cost, starting nothing
$operation = Lakeview::videos()->retryFailed($id);     // OperationData
$cost      = Lakeview::videos()->previewRetryFailed($id); // CostEnvelopeData: what retryFailed() would cost, starting nothing
$operation = Lakeview::videos()->replaceSource($id, $uploadSessionId, $parts); // OperationData; the new file's upload session and its part ETags
$playback  = Lakeview::videos()->playback($id, viewerRef: 'user-42'); // PlaybackData; captions is list<CaptionData>, audioTracks list<PlaybackAudioTrackData>
$translations = Lakeview::videos()->requestCaptionTranslations($id, ['fr', 'de']); // list<CaptionTranslationData>
$cost      = Lakeview::videos()->previewRequestCaptionTranslations($id, ['fr', 'de']); // CostEnvelopeData: what the same request would cost, starting nothing
$chapters  = Lakeview::videos()->replaceChapters($id, [['start' => 0, 'title' => 'Welcome'], ['start' => 90, 'title' => 'Demo', 'description' => 'Optional']]); // ChaptersData; chapters is list<ChapterData> (start, end, title, description). Send the whole list in time order, first at 0. A later processing run never replaces saved chapters; [] removes them, and a later run may then add generated ones
$transcript = Lakeview::videos()->transcript($id);   // TranscriptData with version and timed segments
$updated   = Lakeview::videos()->correctTranscript($id, $transcript->version, [['id' => $segmentId, 'text' => 'Welcome back.']]); // send only changed segments
$file      = Lakeview::videos()->exportTranscript($id, 'vtt'); // TranscriptExportData with filename and content; txt, srt, vtt or json
$cost      = Lakeview::videos()->previewTranscribeAnyway($id); // CostEnvelopeData; starts nothing
$video     = Lakeview::videos()->transcribeAnyway($id); // VideoData, with the run only queued: the transcript and captions appear in its assets later. For a Video Lakeview heard no speech in; 422 unless that check skipped it, or an earlier forced run failed or was refused by spending limits. A 503 `provider_budget_exhausted` is retryable after its delay
$video     = Lakeview::videos()->retranscribe($id, language: null); // VideoData; pass a tag such as 'sq' when the first run heard the wrong language, null to detect it again, with the run only queued. The new transcript replaces the old one, even a corrected one, and its captions are made again; translations of the old one are kept and marked until translated again. 422 while processing or while a transcription runs; 503 `provider_budget_exhausted` is retryable after its delay
$cost      = Lakeview::videos()->previewRetranscribe($id, language: null); // CostEnvelopeData: what retranscribe() would cost, starting nothing
$video     = Lakeview::videos()->moveToFolder($id, $folderId); // VideoData; null takes it out of any folder
$links     = Lakeview::videos()->watchLinks($id);    // list<WatchLinkData>, active links only, url is null
$link      = Lakeview::videos()->createWatchLink($id, ['expiry' => '7d', 'label' => 'Client', 'viewer_watermark' => 'client@example.com']);
$link->url;                                          // shown only on this response; keep $link->id to revoke
            Lakeview::videos()->revokeWatchLink($link->id); // void; 204, harmless twice
$public    = Lakeview::videos()->turnOnPublicLink($id); // PublicLinkData; never expires, no viewer watermark; same link when called again; 422 on a plan that caps link lifetime
$public    = Lakeview::videos()->publicLink($id);    // PublicLinkData; url readable any time; 404 while off
            Lakeview::videos()->turnOffPublicLink($id); // void; 204, harmless twice; turning on again makes a new link
```

A `VideoData` and a `LiveStreamData` carry `customFields` (values by field key), `fieldSchemaId` and `notMatchingFields` (keys of the values that do not match the field schema). A `VideoData` also carries `origin` (`uploaded`, `imported` or `live`) and `liveStreamId` (set only on the recording of a Live Stream). `liveStreams()->reserve()` and `liveStreams()->meeting()` take `field_schema_id` and `custom_fields` the same way `videos()->create()` does. `liveStreams()->updateCustomFields($id, ['custom_fields' => [...]])` replaces every custom field value of a Live Stream; add `field_schema_id` to move it to another field schema.

`expiry` is one of `1h`, `24h`, `7d`, `30d` or `none` (lasts until revoked); the server works out `expiresAt`.

## Folders resource (quick reference)

Folder ids are strings, like every resource id; `FolderData::$parentId` too. A parent or target folder id given as a method argument (`folders()->inside()` and `move()`, `videos()->list()` and `moveToFolder()`, `uploads()` `folderId`) may also be an int and is sent as a string. In a payload array, `parent_id`, `folder_id` and `field_schema_id` must be strings.

```php
$folders = Lakeview::folders()->list();         // list<FolderData>, every folder (all pages)
$folders = Lakeview::folders()->topLevel();     // top-level folders only
$folders = Lakeview::folders()->inside($id);    // folders directly inside that folder
$folder  = Lakeview::folders()->get($id, include: ['subfolders', 'videos']); // FolderData
$folder->videosCount;              // videos directly in the folder; set by list() and get(), null on a folder from a write or an include
$folder->meta['subfolders_count']; // meta is set by get() only
$folder->subfolders;               // list<FolderData>; null unless included, and so is videos
$folder  = Lakeview::folders()->create(['name' => 'Drafts', 'parent_id' => '7']); // returns the existing folder if the name is taken there
$folder  = Lakeview::folders()->update($id, ['name' => 'Renamed']);
$folder  = Lakeview::folders()->move($id, 3);   // null moves it to the top level
           Lakeview::folders()->delete($id);    // void; 204
$links   = Lakeview::folders()->shareLinks($id); // list<FolderShareLinkData>, active links only, url is null
$link    = Lakeview::folders()->createShareLink($id, ['expiry' => 'none', 'label' => 'Team']); // covers subfolders too
           Lakeview::folders()->revokeShareLink($link->id); // void; 204
```

## Team, assets, audio tracks and uploads (quick reference)

```php
$budget    = Lakeview::team()->overageBudget();              // TeamOverageBudgetData
$budget    = Lakeview::team()->updateOverageBudgetCents(25_000); // TeamOverageBudgetData; whole cents (250.00), null clears the budget
$origins   = Lakeview::team()->embedOrigins();               // TeamEmbedOriginsData; ->origins is list<string>, newest first
$origins   = Lakeview::team()->addEmbedOrigin('https://shop.example.com');    // TeamEmbedOriginsData, the list after the change
$origins   = Lakeview::team()->removeEmbedOrigin('https://shop.example.com'); // TeamEmbedOriginsData, the list after the change
$asset     = Lakeview::assets()->update($assetId, $vtt, 'captions.vtt'); // AssetData; corrects a caption in place
$track     = Lakeview::audioTracks()->upload($videoId, '/path/to/dub.mp3', durationSeconds: 142); // AudioTrackData
$track     = Lakeview::audioTracks()->update($audioTrackId, ['label' => 'French dub', 'language' => 'fr']); // AudioTrackData
$check     = Lakeview::uploads()->checkDuplicate($sha256Hex);   // DuplicateContentData; ->video is ?DuplicateVideoData (id, title)
$storage   = Lakeview::team()->storage();                    // StorageStatsData: levelBytes, ledgerBytes, driftBytes, inSync, syncedAt
$usage     = Lakeview::team()->usage();                      // UsageStatsData: meters (list<UsageMeterData>; used and cap in each meter's unit), budget (UsageBudgetData), entitlements->liveStreaming
$asset     = Lakeview::assets()->attach($videoId, 'en', $vtt, 'captions.vtt'); // AssetData; a WebVTT or SRT caption file
$asset     = Lakeview::assets()->get($assetId);                 // AssetData
             Lakeview::assets()->delete($assetId);              // void; 204
$rendition = Lakeview::renditions()->get($renditionId);         // RenditionData
```

Adding and removing an Origin Allowlist entry takes an API Token with `origins:write`. Both calls return `TeamEmbedOriginsData` with the full Origin Allowlist, newest first, and are safe to repeat. An entry is `http` or `https` `scheme://host[:port]` with no path or wildcard; a Team lists at most 50.

## API tokens and search (quick reference)

```php
$tokens = Lakeview::apiTokens()->list();          // list<ApiTokenData>; keys are made in the dashboard, never through the API
          Lakeview::apiTokens()->revoke($tokens[0]->id); // void; 204
$found = Lakeview::search()->query('pricing', folderId: '7', language: 'en'); // SearchResultData: items, count, indexStatus
```

## Live streams (quick reference)

An encoder stream goes `reserve()`, then the encoder connects with the ingest credentials, then `goLive()`, then `end()`.

A reserve is on the `normal` tier (HLS), and `source: 'studio'` is refused: Studio streams start from the Studio, which Lakeview runs itself, and may be `realtime` like meeting streams.

```php
$stream = Lakeview::liveStreams()->reserve(['title' => 'Town hall', 'dvr_mode' => true]); // LiveStreamData; an optional future `scheduled_start_at` shows viewers a countdown (a promise, not a trigger), and `planned_minutes` (default 60, at least 15) how long the booking holds live-server room; plannedMinutes reads it back, null without a scheduled start
$stream->ingest?->serverUrl; $stream->ingest?->streamKey; // shown only on this response; store them now
$stream = Lakeview::liveStreams()->get($stream->id);      // LiveStreamData; feedConnected is true once the encoder sends; viewers is how many watch now (sessions whose player signalled in the last two minutes; your green room monitor is not counted), null unless live
$stream = Lakeview::liveStreams()->updateScheduledStart($stream->id, '2026-01-20T17:00:00Z', plannedMinutes: 90); // the countdown on the watch page; null clears it. plannedMinutes (optional) changes how long the booking holds live-server room; null keeps it. Only an encoder stream that is not live yet can change it; any other gets a 422
$stream = Lakeview::liveStreams()->linkRecording($stream->id, $videoId); // an uploaded Video becomes an ended non-DVR stream's recording (Studio); its live viewing then counts under that Video. 409 if the stream has not ended
$stream = Lakeview::liveStreams()->markNoRecording($stream->id); // an ended non-DVR stream (Studio) gets no recording: the library shows No recording at once instead of waiting. Repeats change nothing; a recording linked later still counts. 409 if the stream has not ended
$stream = Lakeview::liveStreams()->goLive($stream->id);   // prep to live; a stream that is not in prep is a 409
$watch  = Lakeview::liveStreams()->playback($stream->id); // LivePlaybackData: playable, full, overflow, masterUrl, whepUrl. A realtime viewer past the limit gets playable true, overflow true, whepUrl null and the normal-latency HLS in masterUrl; fetch again for low latency once a place frees. For a viewer whose browser plays HLS only itself (no Media Source Extensions, like an iPhone before iOS 17.1) call playback($stream->id, hlsCopy: true): that player stops on a realtime stream's LL-HLS, so it gets the normal-latency HLS. full is true only when that HLS is not available; ask again after a minute
$stream = Lakeview::liveStreams()->end($stream->id);      // ends a live stream, or cancels one that never went live
```

With `dvr_mode` on, the stream becomes a Video shortly after it ends, and `videoId` names it. That Video is the recording: its `origin` is `live` and its `liveStreamId` names the stream. Any other Video has an `origin` of `uploaded` or `imported` and a null `liveStreamId`.

A meeting stream needs no encoder: a bot joins the meeting and sends the feed. `layout` is `speaker` or `gallery`. `start` is `now`, or `scheduled` with a `scheduled_start_at`. The optional `screen_share` says where participants' video goes while someone shares their screen: `overlap`, `beside` (the default) or `hide`. It is fixed once booked; to change it, cancel and book again. `in_english` is required: only an English call gets a live transcript, and captions for any other call are made from the recording.

```php
$stream = Lakeview::liveStreams()->meeting([
    'title' => 'Board call', 'meeting_url' => $meetingUrl, 'layout' => 'speaker', 'start' => 'now', 'in_english' => true,
]);                                                       // LiveStreamData; ->bridge is a LiveBridgeData with the bot's status
```

## Live events (quick reference)

A Live Event is a webinar: a broadcast at a set time with a registration page (`pageUrl`) and a room. It goes live from your encoder, a meeting, the Studio or a ready Video, and shows in Live like one made in the app. A plan without webinars gets 402 `feature_not_on_plan`. Go live and end an `encoder` event with `liveStreams()` and its `liveStreamId`. Webhooks: `WebhookEvent::LIVE_EVENT_SCHEDULED`, `LIVE_EVENT_STARTED`, `LIVE_EVENT_ENDED`, `LIVE_EVENT_CANCELLED`, `LIVE_EVENT_REPLAY_READY` and `REGISTRATION_CREATED`.

```php
$event = Lakeview::liveEvents()->create(['source' => 'encoder', 'title' => 'Product launch', 'scheduled_start_at' => '2026-12-20T15:00:00Z', 'timezone' => 'Europe/Amsterdam']); // LiveEventData; meta['ingest'] (server_url, stream_key) only on this answer
$events = Lakeview::liveEvents()->list(state: 'scheduled', from: '2026-12-01', to: '2026-12-31'); // list<LiveEventData>, latest start first; every cursor page
$event = Lakeview::liveEvents()->get($event->id);           // poll this to follow the state
$event = Lakeview::liveEvents()->update($event->id, ['registration_mode' => 'form', 'room_features' => ['qa' => true]]); // scheduled events only; how people register is fixed once someone has
$event = Lakeview::liveEvents()->reschedule($event->id, '2026-12-21T15:00:00Z', 'Europe/Amsterdam'); // liveStreamId can change: read it from the answer
$reg = Lakeview::liveEvents()->createRegistration($event->id, 'Ada', 'Lovelace', 'ada@example.com', notify: false); // LiveEventRegistrationData; joinUrl only here; an email already signed up comes back as it is
$regs = Lakeview::liveEvents()->registrations($event->id);  // list<LiveEventRegistrationData>, oldest first, with attendance
$reg = Lakeview::liveEvents()->getRegistration($event->id, $reg->id);
Lakeview::liveEvents()->deleteRegistration($event->id, $reg->id); // 409 once the person has opened the room
$link = Lakeview::liveEvents()->createGuestLink($studioEventId);   // StudioGuestLinkData; turns off the link before it; 409 unless a Studio event
Lakeview::liveEvents()->revokeGuestLink($studioEventId);
$event = Lakeview::liveEvents()->cancel($event->id);        // before it airs; then `cancelled`
```

`team()->usage()->live` holds the Live plan's levels (`guestsOnStage`, `roomLevel`, `webinarEmails`), or null on a plan without webinars.

## Screenings (quick reference)

A Screening plays stored Videos on Lakeview's server clock with the regular player: a premiere (one Video at a set time), "go live now" (no `starts_at`), or a 24/7 channel (`items` with `loops`). Creating and changing one needs the `screenings` Plan feature (402 `feature_not_on_plan` without it, and `create_screening` lists `feature: 'screenings'` in `capabilities()->list()`). Reading, cancelling and playback do not, so booked Screenings keep playing after a downgrade. Webhooks: `WebhookEvent::SCREENING_STARTED`, `WebhookEvent::SCREENING_ENDED`.

```php
$premiere  = Lakeview::screenings()->create(['title' => 'Launch', 'label' => 'Premiere', 'starts_at' => '2026-01-20T16:00:00Z', 'video_id' => $videoId]); // ScreeningData, status scheduled
$now       = Lakeview::screenings()->create(['title' => 'Go live now', 'video_id' => $videoId]); // no starts_at: status playing
$channel   = Lakeview::screenings()->create(['title' => 'Lobby', 'loops' => true, 'items' => [['video_id' => $a], ['video_id' => $b]]]); // Pro keeps one looping Screening (422 on loops)
$all       = Lakeview::screenings()->list();         // list<ScreeningData>, newest first (all pages)
$screening = Lakeview::screenings()->get($id);       // title, label, status, startsAt, endedAt, loops, items (list<ScreeningItemData>: videoId, durationMs)
$screening = Lakeview::screenings()->update($id, ['starts_at' => '2026-01-21T16:00:00Z']); // only before it starts; a playing channel takes new items or loops, a playing premiere is a 409
$screening = Lakeview::screenings()->update($id, ['title' => 'Launch replay', 'label' => 'Replay']); // title and label change at once, in any state but ended or cancelled
$screening = Lakeview::screenings()->cancel($id);    // status cancelled; an ended one is a 409
$playback  = Lakeview::screenings()->playback($id);  // ScreeningPlaybackData: passUrl, screeningId; a playlist (clock false) is a 409
$body      = Lakeview::screenings()->passRequest($playback, $viewerRef); // ['screening' => ..., 'viewer_ref' => ...]: the player POSTs it as JSON to passUrl
$playlist  = Lakeview::screenings()->create(['title' => 'Lounge reel', 'clock' => false, 'items' => [['video_id' => $a], ['video_id' => $b]]]); // no clock, no starts_at: playing at once, no webhooks, never counts as a looping Screening
$link      = Lakeview::screenings()->createHlsLink($playlistId, ['label' => 'Lounge partner A', 'expiry' => '30d']); // HlsLinkData; a playlist or a channel only (a premiere is a 422)
$links     = Lakeview::screenings()->hlsLinks($playlistId); // list<HlsLinkData>, active only, each with its url (.m3u8 for outside players), plays and lastPlayedAt
Lakeview::screenings()->revokeHlsLink($link->id);    // stops within about a minute
```

A ready Video with no length, or one not ready, is a 422 on `video_id` or `items.N.video_id`. `starts_at` needs an offset or `Z`.

## Exports (quick reference)

```php
use Lakeview\Sdk\Export\ExportDownloadProgress;

$outcome  = Lakeview::exports()->video($videoId, '/backups/lakeview', tiers: ['renditions', 'assets']); // ExportDownloadOutcome
$outcome->downloadedKeys; $outcome->paused;               // each object lands at /backups/lakeview/<key>
$outcome  = Lakeview::exports()->library('/backups/lakeview', onProgress: fn (ExportDownloadProgress $progress) => true); // every video; blocks until the Export succeeds; return false to pause
$manifest = Lakeview::exports()->manifestForVideo($videoId); // ExportManifestData, when you download the objects yourself
$manifest->urlsByKey();                                   // presigned URLs by object key; they expire after $manifest->expiresInSeconds
```

Without `tiers`, an export holds the Source and the uploaded Assets. A presigned URL that expires during a download is fetched again for you. A download has no limit on its whole length, so a large original finishes on a slow line; it fails, and is tried again, when no byte arrives for 60 seconds. Every key in the manifest is checked before the first download: one key that would write outside the destination throws `UnsafeExportKeyException` and nothing is downloaded. `library()` throws `InvalidArgumentException` for a `maxPolls` below 1, before it creates the Export.

## Webhook endpoints (quick reference)

```php
$endpoint = Lakeview::webhookEndpoints()->create(['url' => 'https://example.com/webhooks/lakeview', 'subscriptions' => ['video.*', 'upload.completed']]); // WebhookEndpointData
$endpoint->signingSecret;                                 // shown only on this response; store it now
$endpoint = Lakeview::webhookEndpoints()->get($endpoint->id);
$endpoint = Lakeview::webhookEndpoints()->update($endpoint->id, ['url' => $url, 'subscriptions' => $subscriptions]); // replaces every setting; send the full state
$endpoint = Lakeview::webhookEndpoints()->rotateSecret($endpoint->id); // WebhookEndpointData; ->signingSecret is shown only here
            Lakeview::webhookEndpoints()->delete($endpoint->id);       // void; 204
$dead     = Lakeview::webhookEndpoints()->deadLetters();   // list<WebhookDeadLetterData>: deliveries that failed on every retry (all pages)
$replayed = Lakeview::webhookEndpoints()->replayDeadLetter($dead[0]->id); // resends the payload as it was first sent
$attempts = Lakeview::webhookEndpoints()->deliveryAttempts(); // list<WebhookDeliveryAttemptData> (all pages); `event` names the event each attempt delivered
```

`Lakeview\Sdk\WebhookEvent` has one constant for every event an endpoint can subscribe to (`WebhookEvent::VIDEO_CREATED` is `video.created`, `WebhookEvent::LIVESTREAM_WENT_LIVE` is `livestream.went_live`). Use them in `subscriptions` and when matching the `event` of a delivery; the wildcards (`*`, `video.*`) stay plain strings.

## Restream destinations (quick reference)

```php
$list = Lakeview::liveStreams()->restreamDestinations($liveStreamId);   // list<RestreamDestinationData>
$dest = Lakeview::liveStreams()->addRestreamDestination($liveStreamId, [
    'label' => 'LinkedIn company page', 'platform' => 'linkedin',      // linkedin, youtube, facebook or other
    'url' => 'rtmps://live-api.linkedin.com/live', 'stream_key' => $key,
]);                                                                      // up to 5; a 6th is a 422
$dest = Lakeview::liveStreams()->changeRestreamDestination($liveStreamId, $dest->id, ['stream_key' => $newKey]);
        Lakeview::liveStreams()->removeRestreamDestination($liveStreamId, $dest->id);
```

The stream key is never read back. `state` is `idle`, `pushing` or `failing`, with `failureReason`; `LiveStreamData::$restreamDestinations` lists them too, as arrays with the API's keys. A change takes effect the next time the feed connects. The `WebhookEvent::LIVESTREAM_RESTREAM_FAILED` and `WebhookEvent::LIVESTREAM_RESTREAM_RECOVERED` webhooks carry the live stream as `data` and the `destination_id` and `reason` in `meta`.

## Daily Rows (quick reference)

```php
$rows = Lakeview::stats()->dailyRows(from: '2026-11-01', to: '2026-11-20');     // list<DailyRowData>, every cursor page
$rows = Lakeview::stats()->dailyRows(changedSince: '2026-11-20T02:00:00Z');     // rows changed since your last read
```

A `DailyRowData` is one Video's totals for one finished UTC day: `videoId`, `date`, `plays`, `loads`, `viewers`, `minutesWatched`, `completionRate` and `averagePercentWatched` (shares from 0 to 1), `changedAt`, `videoDeleted` and `customFields` (the Video's values as they are now). Today's row comes back only when Lakeview counted today early by hand. A late watch can change a row up to 2 days after its day, so a nightly job passes the time of its last read as `changedSince`.

## Live Rows (quick reference)

```php
$rows = Lakeview::stats()->liveRows(from: '2026-11-01', to: '2026-11-20');   // list<LiveRowData>, every cursor page
$rows = Lakeview::stats()->liveRows(changedSince: '2026-11-20T02:00:00Z');   // rows changed since your last read
$rows = Lakeview::stats()->liveRows(liveStreamId: $liveStreamId);            // one Live Stream only
```

A `LiveRowData` is one Live Stream's totals for one finished UTC day: `liveStreamId`, `recordingVideoId` (null until the live has a recording), `date`, `plays`, `loads`, `viewers`, `minutesWatched`, `completionRate` and `averagePercentWatched` (shares from 0 to 1, null until the live has ended) and `changedAt`. Today's row comes back only when Lakeview counted today early by hand. The replay counts on the recording Video's Daily Rows, not here.

## Viewers and Video Totals (quick reference)

```php
$viewers = Lakeview::stats()->viewers($videoId, viewerRef: $viewerRef, changedSince: $lastRead); // list<ViewerRowData>, all cursor pages
$totals  = Lakeview::stats()->totals($videoId);  // VideoTotalsData: live (LiveViewingTotalsData), onDemand and whole (ViewingTotalsData)
```

A `ViewerRowData` is one `viewer_ref`'s viewing of a Video: `viewerRef`, `liveSecondsWatched` (of the Live Stream the Video was recorded from, 0 when there was none), `onDemandSecondsWatched` and `changedAt`; rows are ordered by `viewerRef`. Each part of `VideoTotalsData` has `viewers`, `plays`, `minutesWatched`, `completionRate` and `averagePercentWatched` (shares from 0 to 1); the two shares in `live` are null until the first nightly count after the live has ended, or always for a Video not recorded from a live. Both are counted each night for finished UTC days, so today's viewing is not in them yet, unless Lakeview counted today early by hand.

## Discovery: confirm against the live contract

Two surfaces keep this skill honest. Read them when a detail here is stale or when you need team-specific facts. **The live spec wins on any disagreement with this document.**

- `https://withlakeview.com/docs/llms.txt` — curated index linking the machine-readable OpenAPI spec, the browsable API reference, and the capability endpoint.
- `Lakeview::capabilities()->list()` (`GET /api/v1/capabilities`): a `CapabilitiesData`: `data` is a `list<CapabilityData>` (`id`, `ability`, `feature`, `costModel->meters`, `operation->method`, `operation->path`), and `meta` has `plan` (`webinars`, `studio`) and, for a test account's token, `testAccount` (`expiresAt`, `claimUrl`). `data` is what this specific token can do and which meters each operation counts against, filtered by the token's abilities and the team's plan. Read it before driving an unfamiliar team.
