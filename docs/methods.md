# How to use the Lakeview PHP SDK

The SDK is a plain client for Lakeview's `/api/v1`. Every operation of the API is one method, generated from the API spec, under the resource and method name the API reference gives it. Written by hand are only the connection, retries, the one error type, paging, the multipart upload and the webhook signature check.

## The client

`new Lakeview($baseUrl, $token)` is the client. The examples call it `$lakeview`.

```php
use Lakeview\Sdk\Lakeview;

$lakeview = new Lakeview('https://withlakeview.com/api/v1', $token);
$video = $lakeview->videos()->get($videoId, include: ['renditions', 'assets']); // VideoData
```

How every method is shaped:

- Its arguments are the ids of its path, then `$payload` (the request body as an array with the API's own snake_case keys), then one named argument per query parameter, `include` among them. A filter that takes several words, and `include`, is a list: `tags: ['onboarding', 'product-demo']`.
- A write takes `idempotencyKey` as its last argument. Left out, the SDK makes one and resends it on each retry. Pass your own, 1 to 255 printable ASCII characters, when a retry can come from a new call, such as a queued job that runs twice. The API does not read the key on `testAccounts()->create()`, `liveStreams()->hostPreviewGrant()` and `uploads()->resumeSession()`: a repeat of one of these is done again.
- A list method returns a plain `list` of Data objects. Where the API pages a list, the SDK reads every page.
- A call that can cost something has a dry run beside it, named `...DryRun()`. It sends the same request with `Prefer: dry-run`, starts nothing and returns a `CostEstimateData`.
- An id that is empty, `.` or `..` throws before anything is sent. Any other id is percent-encoded into the path.

## Data classes

An answer is a read-only object under `Lakeview\Sdk\Data\`, with the fields the API spec gives its resource, in camelCase (`$video->createdAt`).

When Lakeview leaves out a field the spec always sends or sends it as `null`, the field reads as `false`, `0`, `''` or `[]`, according to its type. A missing nested object reads as an object with its own fields read the same way. This also applies to a resource's own `meta`.

A property is null only where the API can send no value. A related resource (`VideoData::$folder`) is null, and a related list (`VideoData::$renditions`) empty, unless the request asked for it with `include`. A field shown once, such as `WebhookEndpointData::$signingSecret` or a stream key, is set only on the answer that creates it: store it then. A field that holds a credential prints as `[secret]` in `var_dump()` and `print_r()` and is left out of stack-trace arguments. `dd()`, `dump()`, `json_encode()` and a log context still show it, so never pass such an object to them.

## Uploading a file

`$lakeview->multipartUpload()` creates the Upload Session, sends each part to storage and finalizes. The content type is yours to give and is sent as it is; Lakeview refuses a type it does not take. An upload runs to its end or throws.

```php
use Lakeview\Sdk\Upload\UploadProgress;

$result = $lakeview->multipartUpload()->start(
    filePath: '/path/to/video.mp4',
    contentType: 'video/mp4',
    onProgress: function (UploadProgress $progress): void {
        // $progress->bytesUploaded, ->totalBytes, ->partsCompleted, ->totalParts
    },
    sourceMetadata: ['duration_seconds' => 612, 'resolution_width' => 1920, 'resolution_height' => 1080],
    folderId: null,
);

$result->session; // UploadSessionData
$result->video;   // VideoData

$track = $lakeview->multipartUpload()->audioTrack($videoId, '/path/to/dub.mp3', contentType: 'audio/mpeg', durationSeconds: 142); // AudioTrackData
```

If `multipartUpload()->start()` or `multipartUpload()->audioTrack()` fails while sending a part or finalizing the upload, `$exception->uploadSessionId` gives you the Upload Session id. Otherwise it is `null`. Check the session with `uploads()->get($id)` before retrying.

For a Video upload, pass the id and the same file to `multipartUpload()->resume()` only if the status is `uploading`. It sends only the missing parts. If the finalize answer was lost, the Video may already exist. For a `completed` session, `resume()` throws `LakeviewException` with HTTP status 409. It does not return the Video.

You can also create the Upload Session yourself and keep its id. To replace a Video's Source, add `'replace_video_id' => $videoId` to the array below. The session's `purpose` will be `replace_source`. Only the change in file size counts against your storage Quota.

```php
$session = $lakeview->uploads()->createSession(['file_name' => 'video.mp4', 'file_size' => filesize('/path/to/video.mp4'), 'content_type' => 'video/mp4']);
$result = $lakeview->multipartUpload()->resume($session->id, '/path/to/video.mp4'); // again after a failure, with the same id
```

Lakeview ignores `declared_frame_rate`. It can use `declared_duration_seconds` to refuse an upload before you send the file.

A part that storage fails is tried 3 times. Ask what an upload would cost first with `$lakeview->uploads()->createSessionDryRun([...])`.

## Errors

The SDK throws one error, `Lakeview\Sdk\LakeviewException`. Tell errors apart by `$kind`:

- an error code of the API, such as `resource_not_found`, `validation_failed` or `rate_limited`; `unknown` for an error answer with another code or none
- `transport`: no answer arrived on any try
- `missing_field`: a 2xx answer lacks required `data`, a resource lacks its `id` or a list page lacks `meta.last_page`, `meta.total` or the `meta.next_cursor` key. `$field` names the missing field. The SDK does not retry. The request may have done its work, so read the resource again before repeating a write
- `list_paging`: a paged list could not be read whole
- `storage`: a request to a presigned storage URL failed for good
- `invalid_argument`: the input cannot work; nothing was sent

Its other properties: `errorCode`, `status`, `category` (the API's `meta.category`; null when the answer has none), `title`, `detail`, `remediation`, `retryable`, `retryAfterSeconds`, `docsUrl`, `field`, `uploadSessionId` and `meta` (the error document's top-level `meta`; a quota or budget refusal has the cost estimate under `cost`).

```php
use Lakeview\Sdk\LakeviewException;

try {
    $lakeview->videos()->reprocess($videoId);
} catch (LakeviewException $exception) {
    if ($exception->kind === 'rate_limited') {
        // wait $exception->retryAfterSeconds
    }
}
```

A request is tried up to 3 times when the answer says it can be retried (or is a 429 or 5xx without saying), or when no answer arrives. Only the last failure is thrown.

A GET has up to three tries of 8 seconds each. Writes and the two export calls (`exports()->manifestForVideo()` and `exports()->get()`) have 26 seconds per try and 29 seconds in all, including waits. If an export gets no answer, the SDK retries only if at least 8 seconds remain. A request carrying a file or an upload part has 300 seconds per try.

If Lakeview asks for more than 5 seconds before a retry, the SDK throws immediately. A queued job should wait `$exception->retryAfterSeconds` seconds before trying again.

After a retryable error from finalize or `videos()->replaceSource()`, Lakeview may still finish the work. Read the Upload Session with `uploads()->get($id)` before uploading again. The error message names the session after a finalize. `completed` means it worked, `finalizing` that Lakeview is still working on it, `uploading` that the call can be sent again, and `failed` or `cancelled` that a new upload is needed.

## Links that allow downloads

A Watch Link or a Folder Share Link is for watching only, unless you turn on Allow download with `allows_download`. Then anyone with the link can save the source file, with no login. Both kinds of link have the choice in `$allowsDownload`, also in a list.

```php
$link = $lakeview->videos()->createWatchLink($videoId, ['expiry' => '7d', 'allows_download' => true]);
$link->allowsDownload; // true

$lakeview->videos()->updateWatchLink($link->id, ['allows_download' => false]);
$lakeview->folders()->updateShareLink($shareLinkId, ['allows_download' => true]);
```

A change keeps the link's address, and its answer has no `url`. Turning the choice on needs a paid plan, and a Watch Link cannot have it together with a `viewer_watermark`; both are refused as `validation_failed`. Turning it off works on every plan, but a download address that someone already got works for up to 24 hours. A revoked or expired link cannot be changed (`conflict`). Some recordings stay for watching only through every link.

## Search listing

A Video's Search listing switch (`search_listing`) is off by default. When the owner or an admin turns it on, and the Video can play, the Video's Search markup (`$searchMarkup`) is what a page that embeds the Video prints so a search engine can list it. Otherwise it is null.

```php
$video = $lakeview->videos()->update($videoId, ['title' => $title, 'tags' => $tags, 'search_listing' => true]);
$video->searchListing; // true

$markup = $video->searchMarkup; // VideoSearchMarkupData, or null
$markup->videoObject; // the schema.org VideoObject, as an array with the keys the API sent
$markup->keyMoments;  // list<VideoSearchMarkupKeyMomentsData>, one key moment for each Chapter, with name, startOffset and endOffset in seconds
```

Print `videoObject` as JSON-LD with each `<` written as `\u003c` (`json_encode($markup->videoObject, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES)`), so a title cannot close the script element. Add each key moment to it as a `Clip` in `hasPart`, with your page's address and the time in it. Another member who sends `search_listing` gets `forbidden`.

## Webhooks

`Webhook::verify()` tells whether Lakeview sent a delivery. Refuse the request when it returns false.

```php
use Lakeview\Sdk\Webhook;

$isFromLakeview = Webhook::verify($secret, $rawBody, $headers, tolerance: 300);
```

`$secret` is the endpoint's signing secret, or a list `['new', 'old']` while you rotate it. `$rawBody` is the body exactly as it arrived. `$headers` are the request headers by name, in any case, each a string or a list of strings.

A delivery with a `Lakeview-Signature` header (`t=<seconds>,v1=<hex>`, the HMAC-SHA256 of the time, a dot and the raw body) must match it and be at most `tolerance` seconds from the server's clock. By default, `verify()` refuses a delivery without `Lakeview-Signature`.

For this release, pass `requireTimestamp: false` to accept a delivery on `Signature` alone. It signs only the raw body, so anyone who captures the delivery can send it again at any time. A later breaking release will remove the argument.

Ignore a `meta.event_id` you have already handled. Match the delivery's `event` against the plain event name, such as `processing.completed`.

## Every method

The comment gives what the method does and returns. Arguments are shown by name; the generated docblock of each method has the full description.

### `apiTokens()`

```php
$lakeview->apiTokens()->list(); // List API tokens. Returns list<ApiTokenData>
$lakeview->apiTokens()->revoke($tokenId); // Revoke an API token
```

### `assets()`

```php
$lakeview->assets()->attach($videoId, $payload); // Upload a caption track. Returns AssetData
$lakeview->assets()->delete($assetId); // Delete a caption Asset
$lakeview->assets()->forVideo($videoId); // List a Video's assets. Returns list<AssetData>
$lakeview->assets()->get($assetId); // Read one Asset. Returns AssetData
$lakeview->assets()->update($assetId, $payload); // Correct a caption track in place. Returns AssetData
```

### `audioTracks()`

```php
$lakeview->audioTracks()->createUpload($videoId, $payload); // Start a standalone-audio Upload Session for a Video. Returns UploadSessionData
$lakeview->audioTracks()->finalizeUpload($videoId, $uploadSessionId, $payload); // Finalize a standalone-audio Upload Session. Returns AudioTrackData
$lakeview->audioTracks()->update($audioTrackId, $payload); // Relabel an audio track. Returns AudioTrackData
```

### `capabilities()`

```php
$lakeview->capabilities()->list(); // List capabilities. Returns CapabilityData
```

### `exports()`

If a Video in the manifest's `skipped` list has `reason` set to `trim_pending`, read the export again once the Video's cut plays.

```php
$lakeview->exports()->create($payload); // Start a whole-library export. Returns ExportOperationData
$lakeview->exports()->get($exportId); // Poll a whole-library Export. Returns ExportOperationData
$lakeview->exports()->manifestForVideo($videoId, $tiers); // Export a single Video as a list of presigned download URLs. Returns ExportManifestData
```

### `fieldSchemas()`

```php
$lakeview->fieldSchemas()->list(); // List field schemas. Returns list<FieldSchemaData>
```

### `folders()`

```php
$lakeview->folders()->create($payload, $include); // Create a Folder. Returns FolderData
$lakeview->folders()->createShareLink($folderId, $payload); // Create a Folder share link. Returns CreatedFolderShareLinkData
$lakeview->folders()->delete($folderId); // Delete a Folder
$lakeview->folders()->get($folderId, $include); // Retrieve a Folder. Returns FolderData
$lakeview->folders()->list($parentId, $include); // List Folders. Returns list<FolderData>
$lakeview->folders()->move($folderId, $payload, $include); // Move a Folder. Returns FolderData
$lakeview->folders()->revokeShareLink($shareLinkId); // Revoke a Folder share link
$lakeview->folders()->shareLinks($folderId); // List a Folder's share links. Returns list<FolderShareLinkData>
$lakeview->folders()->update($folderId, $payload, $include); // Rename a Folder. Returns FolderData
$lakeview->folders()->updateShareLink($shareLinkId, $payload); // Change a Folder share link. Returns FolderShareLinkData
```

### `imports()`

```php
$lakeview->imports()->createFromUrl($payload); // Create a Video from a caller-controlled URL. Returns ImportOperationData
$lakeview->imports()->get($importId); // Poll an Import. Returns ImportOperationData
$lakeview->imports()->retry($importId); // Retry an Import. Returns ImportOperationData
```

### `liveEvents()`

```php
$lakeview->liveEvents()->addFile($liveEventId, ['file' => $path]); // Add a PDF for the viewers. Returns EventFileData
$lakeview->liveEvents()->cancel($liveEventId); // Cancel a Live Event. Returns LiveEventData
$lakeview->liveEvents()->create($payload); // Create a Live Event. Returns LiveEventData
$lakeview->liveEvents()->createGuestLink($liveEventId); // Make a Studio guest link. Returns StudioGuestLinkData
$lakeview->liveEvents()->createRegistration($liveEventId, $payload); // Add a registration. Returns AddedLiveEventRegistrationData
$lakeview->liveEvents()->deleteFile($liveEventId, $eventFileId); // Remove a file
$lakeview->liveEvents()->deleteRegistration($liveEventId, $registrationId); // Remove a registration
$lakeview->liveEvents()->files($liveEventId); // List a Live Event's files. Returns list<EventFileData>
$lakeview->liveEvents()->get($liveEventId); // Read a Live Event. Returns LiveEventData
$lakeview->liveEvents()->getRegistration($liveEventId, $registrationId); // Read a registration. Returns LiveEventRegistrationData
$lakeview->liveEvents()->list($state, $from, $to); // List the caller's Live Events. Returns list<LiveEventData>
$lakeview->liveEvents()->registrations($liveEventId); // List a Live Event's registrations. Returns list<LiveEventRegistrationData>
$lakeview->liveEvents()->replaceFile($liveEventId, $eventFileId, ['file' => $path]); // Replace a file. Returns EventFileData
$lakeview->liveEvents()->reschedule($liveEventId, $payload); // Reschedule a Live Event. Returns LiveEventData
$lakeview->liveEvents()->revokeGuestLink($liveEventId); // Revoke the Studio guest link
$lakeview->liveEvents()->sendRegistrationLink($liveEventId, $registrationId); // Send a registrant their link again
$lakeview->liveEvents()->shareFile($liveEventId, $eventFileId); // Show a prepared file to the viewers. Returns EventFileData
$lakeview->liveEvents()->update($liveEventId, $payload); // Edit a Live Event. Returns LiveEventData
```

### `liveStreams()`

```php
$lakeview->liveStreams()->addRestreamDestination($liveStreamId, $payload); // Add a restream destination. Returns RestreamDestinationData
$lakeview->liveStreams()->changeRestreamDestination($liveStreamId, $restreamDestinationId, $payload); // Change a restream destination. Returns RestreamDestinationData
$lakeview->liveStreams()->end($liveStreamId); // End or cancel a Live Stream. Returns LiveStreamData
$lakeview->liveStreams()->get($liveStreamId); // Read a Live Stream. Returns LiveStreamData
$lakeview->liveStreams()->goLive($liveStreamId); // Go Live. Returns LiveStreamData
$lakeview->liveStreams()->hostPreviewGrant($liveStreamId); // Get a host-preview grant for a Live Stream. Returns LiveHostPreviewGrantData
$lakeview->liveStreams()->linkRecording($liveStreamId, $payload); // Set a Live Stream's recording. Returns LiveStreamData
$lakeview->liveStreams()->list(); // List the caller's Live Streams. Returns list<LiveStreamData>
$lakeview->liveStreams()->markNoRecording($liveStreamId); // Say a Live Stream gets no recording. Returns LiveStreamData
$lakeview->liveStreams()->meeting($payload); // Bring a meeting live. Returns LiveStreamData
$lakeview->liveStreams()->playback($liveStreamId, $hlsCopy); // Fetch playback credentials for a Live Stream. Returns LivePlaybackData
$lakeview->liveStreams()->prepare($liveStreamId); // Prepare now: ready a scheduled Live Stream for its encoder early; read its Live Preparation, preparation['state'], until it is 'ready'. Returns LiveStreamData
$lakeview->liveStreams()->removeRestreamDestination($liveStreamId, $restreamDestinationId); // Remove a restream destination
$lakeview->liveStreams()->reserve($payload); // Reserve an encoder Live Stream. Returns LiveStreamCredentialData
$lakeview->liveStreams()->restreamDestinations($liveStreamId); // List a Live Stream's restream destinations. Returns list<RestreamDestinationData>
$lakeview->liveStreams()->updateCustomFields($liveStreamId, $payload); // Update a Live Stream's custom fields. Returns LiveStreamData
$lakeview->liveStreams()->updateScheduledStart($liveStreamId, $payload); // Move a Live Stream's scheduled start. Returns LiveStreamData
```

### `operations()`

```php
$lakeview->operations()->cancel($operationId, $include); // Cancel an Operation. Returns OperationData
$lakeview->operations()->get($operationId, $include); // Poll an Operation. Returns OperationData
```

### `renditions()`

```php
$lakeview->renditions()->get($renditionId); // Read one Rendition. Returns RenditionData
```

### `screenings()`

```php
$lakeview->screenings()->cancel($screeningId); // Cancel a Screening. Returns ScreeningData
$lakeview->screenings()->create($payload); // Create a Screening. Returns ScreeningData
$lakeview->screenings()->createHlsLink($screeningId, $payload); // Create an HLS link. Returns HlsLinkData
$lakeview->screenings()->get($screeningId); // Read a Screening. Returns ScreeningData
$lakeview->screenings()->hlsLinks($screeningId); // List a Screening's HLS links. Returns list<HlsLinkData>
$lakeview->screenings()->list(); // List the Team's Screenings. Returns list<ScreeningData>
$lakeview->screenings()->playback($screeningId); // Fetch playback details for a Screening. Returns ScreeningPlaybackData
$lakeview->screenings()->update($screeningId, $payload); // Update a Screening. Returns ScreeningData
```

### `search()`

```php
$lakeview->search()->query($q, $videoId, $videoIds, $folderId, $language, $dateFrom, $dateTo, $perVideoCap, $relaxDedup, $relaxCap); // Search video moments. Returns SearchData
```

### `stats()`

```php
$lakeview->stats()->dailyRows($from, $to, $changedSince); // List Daily Rows. Returns list<DailyRowData>
$lakeview->stats()->liveRows($from, $to, $changedSince, $liveStreamId); // List Live Rows. Returns list<LiveRowData>
$lakeview->stats()->totals($videoId); // Get a Video's Totals. Returns VideoTotalsData
$lakeview->stats()->viewers($videoId, $viewerRef, $changedSince); // List a Video's Viewer Rows. Returns list<ViewerRowData>
```

### `team()`

```php
$lakeview->team()->addEmbedOrigin($payload); // Add an origin to the Team's Origin Allowlist. Returns TeamEmbedOriginsData
$lakeview->team()->embedOrigins(); // Get the Team's embed origins. Returns TeamEmbedOriginsData
$lakeview->team()->overageBudget(); // Get the overage budget. Returns TeamOverageBudgetData
$lakeview->team()->removeEmbedOrigin($origin); // Remove an origin from the Team's Origin Allowlist. Returns TeamEmbedOriginsData
$lakeview->team()->storage(); // Get storage sync status. Returns StorageSyncStatusData
$lakeview->team()->updateOverageBudgetCents($payload); // Set or clear the overage budget. Returns TeamOverageBudgetData
$lakeview->team()->usage(); // Get the Team's usage. Returns TeamUsageData
```

### `testAccounts()`

```php
$lakeview->testAccounts()->create(); // Create a test account. Returns TestAccountData
```

### `uploads()`

```php
$lakeview->uploads()->cancel($uploadSessionId); // Cancel an Upload Session. Returns UploadSessionData
$lakeview->uploads()->checkDuplicate($contentHash); // Check for duplicate content. Returns DuplicateContentData
$lakeview->uploads()->createSession($payload); // Start an Upload Session. Returns UploadSessionData
$lakeview->uploads()->createSessionDryRun($payload); // What createSession() would cost; starts nothing. Returns CostEstimateData
$lakeview->uploads()->finalize($uploadSessionId, $payload, $include); // Finalize an Upload Session. Returns VideoData
$lakeview->uploads()->get($uploadSessionId); // Retrieve an Upload Session. Returns UploadSessionData
$lakeview->uploads()->resumeSession($uploadSessionId); // Resume an Upload Session. Returns UploadSessionData
```

### `videos()`

```php
$lakeview->videos()->archive($videoId, $include); // Archive a Video. Returns VideoData
$lakeview->videos()->correctTranscript($videoId, $payload); // Correct a Video's Transcript. Returns TranscriptData
$lakeview->videos()->create($payload, $include); // Create a Video. Returns VideoData
$lakeview->videos()->createWatchLink($videoId, $payload); // Create a watch link. Returns CreatedWatchLinkData
$lakeview->videos()->delete($videoId); // Delete a Video
$lakeview->videos()->deleteTag($tagId); // Delete a tag
$lakeview->videos()->exportTranscript($videoId, $format); // Export a Video's Transcript. Returns TranscriptExportData
$lakeview->videos()->get($videoId, $include); // Retrieve a Video. Returns VideoData
$lakeview->videos()->list($folderId, $includeSubfolders, $tags, $customFieldsMissing, $notMatchingFields, $search, $status, $origin, $customFields, $include); // List Videos. Returns list<VideoData>
$lakeview->videos()->moveToFolder($videoId, $payload, $include); // Move a Video to a Folder. Returns VideoData
$lakeview->videos()->playback($videoId, $viewerRef); // Fetch playback credentials for a Video. Returns PlaybackData
$lakeview->videos()->publicLink($videoId); // Get a Video's public link. Returns PublicLinkData
$lakeview->videos()->renameTag($tagId, $payload); // Rename a tag. Returns TagData
$lakeview->videos()->renditions($videoId); // List a Video's renditions. Returns list<RenditionData>
$lakeview->videos()->replaceChapters($videoId, $payload); // Replace a Video's chapters. Returns ChaptersData
$lakeview->videos()->replaceSource($videoId, $payload, $include); // Replace a Video's Source. Returns OperationData
$lakeview->videos()->reprocess($videoId, $include); // Reprocess a Video. Returns OperationData
$lakeview->videos()->reprocessDryRun($videoId, $include); // What reprocess() would cost; starts nothing. Returns CostEstimateData
$lakeview->videos()->requestCaptionTranslations($videoId, $payload); // Request a caption translation. Returns list<CaptionTranslationData>
$lakeview->videos()->requestCaptionTranslationsDryRun($videoId, $payload); // What requestCaptionTranslations() would cost; starts nothing. Returns CostEstimateData
$lakeview->videos()->retranscribe($videoId, $payload, $include); // Transcribe a Video again. Returns VideoData
$lakeview->videos()->retranscribeDryRun($videoId, $payload, $include); // What retranscribe() would cost; starts nothing. Returns CostEstimateData
$lakeview->videos()->retryFailed($videoId, $include); // Retry a Video's failed stages. Returns OperationData
$lakeview->videos()->retryFailedDryRun($videoId, $include); // What retryFailed() would cost; starts nothing. Returns CostEstimateData
$lakeview->videos()->revokeWatchLink($watchLinkId); // Revoke a watch link
$lakeview->videos()->tags(); // List tags. Returns list<TagData>
$lakeview->videos()->transcribeAnyway($videoId, $include); // Transcribe a Video anyway. Returns VideoData
$lakeview->videos()->transcribeAnywayDryRun($videoId, $include); // What transcribeAnyway() would cost; starts nothing. Returns CostEstimateData
$lakeview->videos()->transcript($videoId); // Fetch a Video's Transcript. Returns TranscriptData
$lakeview->videos()->turnOffPublicLink($videoId); // Turn off a Video's public link
$lakeview->videos()->turnOnPublicLink($videoId); // Turn on a Video's public link. Returns PublicLinkData
$lakeview->videos()->update($videoId, $payload, $include); // Update a Video's metadata. Returns VideoData
$lakeview->videos()->updateWatchLink($watchLinkId, $payload); // Change a watch link. Returns WatchLinkData
$lakeview->videos()->watchLinks($videoId); // List a Video's watch links. Returns list<WatchLinkData>
```

### `viewers()`

```php
$lakeview->viewers()->delete($viewerRef); // Delete a viewer
```

### `webhookEndpoints()`

```php
$lakeview->webhookEndpoints()->create($payload); // Create a webhook endpoint. Returns WebhookEndpointData
$lakeview->webhookEndpoints()->deadLetters(); // List webhook dead letters. Returns list<WebhookDeadLetterData>
$lakeview->webhookEndpoints()->delete($webhookEndpointId); // Delete a webhook endpoint
$lakeview->webhookEndpoints()->deliveryAttempts(); // List webhook delivery attempts. Returns list<WebhookDeliveryAttemptData>
$lakeview->webhookEndpoints()->get($webhookEndpointId); // Get a webhook endpoint. Returns WebhookEndpointData
$lakeview->webhookEndpoints()->list(); // List webhook endpoints. Returns list<WebhookEndpointData>
$lakeview->webhookEndpoints()->replayDeadLetter($deadLetterId); // Replay a webhook dead letter. Returns WebhookDeadLetterData
$lakeview->webhookEndpoints()->rotateSecret($webhookEndpointId); // Rotate the signing secret. Returns WebhookEndpointData
$lakeview->webhookEndpoints()->update($webhookEndpointId, $payload); // Update a webhook endpoint. Returns WebhookEndpointData
```

## Confirm against the live contract

**The live spec wins on any disagreement with this document.** `https://withlakeview.com/docs/llms.txt` links the OpenAPI spec and the API reference. `$lakeview->capabilities()->list()` says what this token can do and what each operation counts against.
