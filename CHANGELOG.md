# Changelog

## [0.21.1](https://github.com/withlakeview/lakeview-php-sdk/compare/v0.21.0...v0.21.1) (2026-12-31)

### Features

* pass replace_video_id to createSession() to replace a Video's Source ([#318](https://github.com/withlakeview/lakeview-php-sdk/issues/318)) ([34a7131](https://github.com/withlakeview/lakeview-php-sdk/commit/34a7131d16cd62630d61b6884d30f487c85cf61c))

## [0.21.0](https://github.com/withlakeview/lakeview-php-sdk/compare/v0.20.0...v0.21.0) (2026-12-31)

This release reads older Lakeview servers: a field they do not send yet reads as empty instead of throwing `missing_field`. A finished Export's `skipped` reads as an empty list, so `exports()->manifestForVideo()` and `exports()->get()` work again against a Lakeview that does not send it.

### ⚠ BREAKING CHANGES

* A server wait of more than 5 seconds (`meta.retry_after_seconds` or `Retry-After`) is no longer slept. The SDK throws `LakeviewException` at once with `retryAfterSeconds` set, so a queued job or command that relied on the SDK waiting must wait that long itself.

### Features

* a failed `multipartUpload()->start()` or audio track upload gives the Upload Session's id on the exception, to resume the file. A completed session cannot be resumed ([#314](https://github.com/withlakeview/lakeview-php-sdk/issues/314)) ([bb98c11](https://github.com/withlakeview/lakeview-php-sdk/commit/bb98c11))

### Bug Fixes

* a field an older Lakeview leaves out of an answer reads as empty instead of failing the call ([#315](https://github.com/withlakeview/lakeview-php-sdk/issues/315)) ([c922bd2](https://github.com/withlakeview/lakeview-php-sdk/commit/c922bd2))
* writes and the two export reads get 26 seconds per try and 29 seconds in all, including retries, so a slow write is not cut and sent again. A write against a Lakeview that never answers takes up to 29 seconds to fail ([#314](https://github.com/withlakeview/lakeview-php-sdk/issues/314)) ([bb98c11](https://github.com/withlakeview/lakeview-php-sdk/commit/bb98c11))
* an export read that got no answer is not tried again with too little time to finish ([#314](https://github.com/withlakeview/lakeview-php-sdk/issues/314)) ([bb98c11](https://github.com/withlakeview/lakeview-php-sdk/commit/bb98c11))

## [0.20.0](https://github.com/withlakeview/lakeview-php-sdk/compare/v0.19.1...v0.20.0) (2026-12-30)

### ⚠ BREAKING CHANGES

* `multipartUpload()->start()` takes the content type as its second argument, before `onProgress`, and `multipartUpload()->audioTrack()` as its third, before the duration. The SDK no longer reads it from the file ending, so `start($path)` and `start($path, $onProgress)` must name it: `start($path, 'video/mp4', $onProgress)`.
* An upload has no pause. What `onProgress` returns is not read, and `UploadResult::$video` is never null. To continue an upload after a failure, make the Upload Session with `uploads()->createSession()` and send the file with `multipartUpload()->resume()`.
* `LakeviewException::$category` is the API's `meta.category` and nothing else. An error answer without it has a null category, where the SDK used to fill in the category it kept for the code.
* A caller's `idempotencyKey` that is not 1 to 255 printable ASCII characters throws `invalid_argument` before anything is sent.
* `VideoData` has two new constructor arguments, `searchListing` and `searchMarkup`, after `processingStages`. Code that makes a `VideoData` with arguments by position must add them.

### Features

* a Video's Search listing switch and its Search markup ([#309](https://github.com/withlakeview/lakeview-php-sdk/issues/309)) ([bb6f3ee](https://github.com/withlakeview/lakeview-php-sdk/commit/bb6f3eeec9fd045b759af4d1abcfd74467fcad1d))
* a Video from a server that does not send the Search fields yet reads as not listed: `searchListing` is false and `searchMarkup` is null ([#309](https://github.com/withlakeview/lakeview-php-sdk/issues/309)) ([bb6f3ee](https://github.com/withlakeview/lakeview-php-sdk/commit/bb6f3eeec9fd045b759af4d1abcfd74467fcad1d))
* an upload takes its content type and has no pause, and an error's category is the API's own ([#312](https://github.com/withlakeview/lakeview-php-sdk/issues/312)) ([4e49a1b](https://github.com/withlakeview/lakeview-php-sdk/commit/4e49a1b3aafb777423033b5052fdd021087e9fdf))
* every write takes `idempotencyKey`: `testAccounts()->create()`, `liveStreams()->hostPreviewGrant()` and `uploads()->resumeSession()` have the argument too, though the API does not read the key on them ([#312](https://github.com/withlakeview/lakeview-php-sdk/issues/312)) ([4e49a1b](https://github.com/withlakeview/lakeview-php-sdk/commit/4e49a1b3aafb777423033b5052fdd021087e9fdf))

## [0.19.1](https://github.com/withlakeview/lakeview-php-sdk/compare/v0.19.0...v0.19.1) (2026-12-30)


### Features

* an Export lists the Videos it skipped ([#308](https://github.com/withlakeview/lakeview-php-sdk/issues/308)) ([0ba052c](https://github.com/withlakeview/lakeview-php-sdk/commit/0ba052cf84f07c441d5def4b56be480457ba3f54))
  From 0.19.1, `exports()->manifestForVideo()` and `exports()->get()` for a successful Export throw `LakeviewException` (`missing_field`) when the Manifest lacks `skipped`. Stay on 0.19.0 for exports until Lakeview sends it. The next release after 0.20.0 reads `skipped` as an empty list when an older Lakeview leaves it out, so you can leave 0.19.0 without getting `missing_field`.
* the error kind overage_limit_reached ([#306](https://github.com/withlakeview/lakeview-php-sdk/issues/306)) ([3fdd01c](https://github.com/withlakeview/lakeview-php-sdk/commit/3fdd01c8065b6bbdf8e4b5dd3344e37ad5237170))


### Documentation

* each field of a Video an Export skipped says what it holds ([#310](https://github.com/withlakeview/lakeview-php-sdk/issues/310)) ([d68221c](https://github.com/withlakeview/lakeview-php-sdk/commit/d68221c5f28677c7b950bc34d4aa53e6f660c96e))

## [0.19.0](https://github.com/withlakeview/lakeview-php-sdk/compare/v0.18.0...v0.19.0) (2026-12-29)


### ⚠ BREAKING CHANGES

* Webhook::verify() requires the Lakeview-Signature header by default, so a delivery signed only with Signature is refused. Pass requireTimestamp: false to accept it for this release; that argument is removed in a later breaking release.

### Features

* a webhook delivery without a timestamp is refused by default ([#303](https://github.com/withlakeview/lakeview-php-sdk/issues/303)) ([06768f1](https://github.com/withlakeview/lakeview-php-sdk/commit/06768f1162768f703609c1c2062fa8698864c45a))


### Documentation

* adding a registration to an event that repeats is a 409 from two minutes before its start ([#303](https://github.com/withlakeview/lakeview-php-sdk/issues/303)) ([06768f1](https://github.com/withlakeview/lakeview-php-sdk/commit/06768f1162768f703609c1c2062fa8698864c45a))

## [0.18.0](https://github.com/withlakeview/lakeview-php-sdk/compare/v0.17.0...v0.18.0) (2026-12-28)


### ⚠ BREAKING CHANGES

* this repository is now the plain PHP package `lakeview/php-sdk`. The service provider, the config file, the `lakeview.webhook` middleware and the Laravel Boost files are in `lakeview/laravel-sdk`, which requires this package. A Laravel app keeps `composer require lakeview/laravel-sdk`.

### Features

* a Watch Link and a Folder share link can allow downloads ([#301](https://github.com/withlakeview/lakeview-php-sdk/issues/301)) ([035801c](https://github.com/withlakeview/lakeview-php-sdk/commit/035801cd4d2adc5faa07468f6e186e382b0ac32f))
* an Operation's subject, a registrant's link again and deleting a viewer ([#295](https://github.com/withlakeview/lakeview-php-sdk/issues/295)) ([9f50f2a](https://github.com/withlakeview/lakeview-php-sdk/commit/9f50f2a5693cbb6b1b28b4d3d15b70f64eedbccb))
* make the SDK a plain PHP package, lakeview/php-sdk ([#300](https://github.com/withlakeview/lakeview-php-sdk/issues/300)) ([d9ee96c](https://github.com/withlakeview/lakeview-php-sdk/commit/d9ee96cf7cff14ea07ff3b976d316dd6075beee2))
* support PHP 8.3 and 8.4, and Laravel 12 ([#299](https://github.com/withlakeview/lakeview-php-sdk/issues/299)) ([e9516cc](https://github.com/withlakeview/lakeview-php-sdk/commit/e9516ccfb2ea50330c3c5619bdf893e3c37037b9))


### Bug Fixes

* give a call that finishes an upload 29 seconds in all ([#298](https://github.com/withlakeview/lakeview-php-sdk/issues/298)) ([f40343f](https://github.com/withlakeview/lakeview-php-sdk/commit/f40343fb72f8e2bc7a3a2ad29d89111cc5f0fc07))
* tell a redirect, a wrong next cursor and an empty error detail as what they are ([#294](https://github.com/withlakeview/lakeview-php-sdk/issues/294)) ([097cb55](https://github.com/withlakeview/lakeview-php-sdk/commit/097cb55df8076d019f7b05f5f23c8e5ffef162d3))


### Documentation

* name the webhook that says a video is ready ([#297](https://github.com/withlakeview/lakeview-php-sdk/issues/297)) ([03629cf](https://github.com/withlakeview/lakeview-php-sdk/commit/03629cf3fff2106b873afd5d24431740eaf7c1ed))
* say when a booked event or stream is cut off ([#292](https://github.com/withlakeview/lakeview-php-sdk/issues/292)) ([a6d16a7](https://github.com/withlakeview/lakeview-php-sdk/commit/a6d16a7178d837251148b02e0dec3f584ba74dad))
* viewers of a normal live stream are about 20 seconds behind ([#296](https://github.com/withlakeview/lakeview-php-sdk/issues/296)) ([aa3079e](https://github.com/withlakeview/lakeview-php-sdk/commit/aa3079eef97dbc41a9f76330a4e611cc7e3f4123))

## [0.17.0](https://github.com/withlakeview/lakeview-php-sdk/compare/v0.16.0...v0.17.0) (2026-12-26)


### ⚠ BREAKING CHANGES

* LakeviewException has no kind live_disabled. The API no longer returns that code; an error with it would now read as kind unknown.

### Features

* Event Files, and more time for a request that carries a file ([#289](https://github.com/withlakeview/lakeview-php-sdk/issues/289)) ([ad3c320](https://github.com/withlakeview/lakeview-php-sdk/commit/ad3c3200975dd0e0fcf07a72b653fa54b3630e83))
* a restream destination's delivery and deliveryRefusal; the spec copy matches lakeview's ([#283](https://github.com/withlakeview/lakeview-php-sdk/issues/283)) ([d5f53ba](https://github.com/withlakeview/lakeview-php-sdk/commit/d5f53baa407df93516cbb2449f24e3dab2a7d7c5))
* no live_disabled error kind, which the API no longer returns; the spec copy matches lakeview's, adding expected_viewers and ingest_server_url ([#281](https://github.com/withlakeview/lakeview-php-sdk/issues/281)) ([925a2a6](https://github.com/withlakeview/lakeview-php-sdk/commit/925a2a62860e4ee3e70f774e2902a4d46fa2c9eb))
* plan how long an event lasts, and the registration.cancelled webhook ([#290](https://github.com/withlakeview/lakeview-php-sdk/issues/290)) ([1f9dcd2](https://github.com/withlakeview/lakeview-php-sdk/commit/1f9dcd20df805ecd775f4e7de3d97afa2c6a9ba5))
* prepare a live stream now and read its preparation; upload_size_unverified is a kind of its own ([#280](https://github.com/withlakeview/lakeview-php-sdk/issues/280)) ([f3f85d8](https://github.com/withlakeview/lakeview-php-sdk/commit/f3f85d89d5839459b9c03ada6effba1cd9ee95ad))
* the webhook middleware checks the timestamped signature and refuses an old delivery ([#285](https://github.com/withlakeview/lakeview-php-sdk/issues/285)) ([bc2c1a2](https://github.com/withlakeview/lakeview-php-sdk/commit/bc2c1a238a6c7dcb39ebafdfe301e52ab45efc61))


### Bug Fixes

* uploads work without a booted Laravel application ([#282](https://github.com/withlakeview/lakeview-php-sdk/issues/282)) ([3845794](https://github.com/withlakeview/lakeview-php-sdk/commit/3845794f8a25e0c660b1a0c480e15234a2518515))


### Documentation

* say when playback of an event that requires registration is refused ([#287](https://github.com/withlakeview/lakeview-php-sdk/issues/287)) ([5dbdcdb](https://github.com/withlakeview/lakeview-php-sdk/commit/5dbdcdb4509272ffb90a530fb3951084c4f92622))

## [0.16.0](https://github.com/withlakeview/lakeview-php-sdk/compare/v0.15.1...v0.16.0) (2026-12-16)


### ⚠ BREAKING CHANGES

* the SDK is generated from the API spec (0.7.0) and is a plain client. What a caller of 0.15.1 changes:
    - The SDK throws one error, `Lakeview\Sdk\LakeviewException`. Every class under `Lakeview\Sdk\Exceptions`, `StoragePutException` and `StorageGetException` are gone. Tell errors apart by `$exception->kind`, which is the API's error code (`resource_not_found`, `rate_limited`), `unknown`, or the SDK's own `transport`, `missing_field`, `list_paging`, `storage` and `invalid_argument`. The cost estimate of a refusal is in `$exception->meta['cost']`.
    - Every resource method has the name the SDK hub gives its operation, the same in every Lakeview SDK. A method takes the ids of its path, then the request body as an array with the API's keys, then one argument per query parameter. The methods written by hand are gone, so some calls changed name or arguments, such as `liveEvents()->createRegistration($liveEventId, ['first_name' => ..., 'last_name' => ..., 'email' => ...])`.
    - A filter that takes several words is a list of strings, and so is `include`, as in `videos()->list(tags: ['onboarding', 'product-demo'], include: ['folder'])`. `videos()->list()` takes `tags`, `customFieldsMissing` and `origin` this way, and `exports()->manifestForVideo()` its `tiers`.
    - A call that can cost something has its dry run beside it as `...DryRun()`, with the same arguments, returning a `CostEstimateData`. The `preview...()` methods are gone.
    - Request classes are named `Lakeview\Sdk\Requests\{Resource}\{Method}Request`, such as `Requests\Videos\GetRequest`, with `{Method}DryRunRequest` for a dry run.
    - There is one Data class per resource or inline object of the API spec, named after it, so several were renamed. `CostEnvelopeData` is `CostEstimateData`, `CreatedByData` is `MakerData`, and the registration `createRegistration()` returns is `AddedLiveEventRegistrationData`. A Data class has no `$meta` array. The fields of a resource's own `meta` are properties, such as `FolderData::$videosCount`.
    - Every class under `Lakeview\Sdk\Data` has the spec's shape. Constructor arguments follow the spec's order with no defaults, so build one with named arguments and name every argument, or read it with `fromJsonApi()`. A related resource is null, and a related list empty, unless the request asked for it with `include`. `toArray()` is gone.
    - A nested object of the API is its own Data class, named after its owner and its field. `OperationData::$progress` is an `OperationProgressData`, `$error` an `OperationErrorData`, and an export or import is an `ExportOperationData` or `ImportOperationData` with its counts in `$rollup`. Flattened properties such as `OperationData::$progressPercentage`, `ImportData::$rollupTotal` and `LiveEventData::$ingestServerUrl` are gone.
    - Every id is a string, as the API spec says, so `$teamId`, `FolderData::$parentId`, `VideoData::$folderId`, `$fieldSchemaId`, `MakerData::$id` and the rest are strings. A payload goes out as you give it, so an id in it must be a string.
    - An answer without a field the API always sends throws a `LakeviewException` of kind `missing_field`. `TeamUsageMetersData::$unit` (was `UsageMeterData`) and `WebhookDeliveryAttemptData::$event` are such fields and are `string`, not `?string`. `TranscriptSegmentsData` (was `TranscriptSegmentData`) reads an answer without `speaker` or `speaker_name` as null.
    - A file is uploaded with `$lakeview->multipartUpload()`, which has `start()`, `resume()` and `audioTrack()`. `uploads()->start()`, `resume()` and `preview()` and `audioTracks()->upload()` are gone. `UploadResult` and `UploadProgress` live in `Lakeview\Sdk\Upload`. `UploadResult::isComplete()` is gone, and a paused upload has a null `video`. `UploadPlan` is gone, and an Upload Session's `presignedUrls`, `completedParts`, `partSize` and `totalParts` are on `UploadSessionData`.
    - `capabilities()->list()` returns one `CapabilityData` with `actions`, `plan` and `testAccount`.
    - `FolderData::$videosCount` and `$subfoldersCount` are read from the Folder's own `meta` and are null where the API does not send them. `VideoData::$renditionIds`, `$assetIds` and `$latestProcessingJobId` are gone, so ask for `renditions`, `assets` and `latestProcessingJob` (a `ProcessingJobData`) with `include`. `LiveStreamData` has no `availableActions`, and `VideoData::$availableActions` stays.
    - `WebhookSecretData` is gone, and `webhookEndpoints()->rotateSecret()` returns the `WebhookEndpointData` with the new `signingSecret`. `RestreamDestinationData::fromEmbedded()`, `ScreeningPlaybackData::passRequest()` and `Lakeview\Sdk\Export\ExportPoll` are gone too.
    - `search()->query()` takes its filters as named arguments (`videoId`, `videoIds`, `folderId`, `language`, `dateFrom`, `dateTo`, `perVideoCap`, `relaxDedup`, `relaxCap`), not an array, and its first argument is named `$q`.
    - Helpers are removed. The `Lakeview` facade and the `lakeview-sdk` container alias (inject `Lakeview\Sdk\Lakeview`), the `lakeview:test-account` command, the export download (`exports()->video()` and `library()`, so download the URLs of `exports()->manifestForVideo()` yourself), `operations()->wait()` and `track()` with the `OperationStatus` enum (read `operations()->get()` until `status` is final), the `X-Trace-Id` header and `$traceId`, the `WebhookEvent` constants (use the event names as strings), and the random extra wait between retries.

### Features

* a Video's availableActions and a listed Folder's videosCount, read from the resource's own meta ([#276](https://github.com/withlakeview/lakeview-php-sdk/issues/276)) ([ffed915](https://github.com/withlakeview/lakeview-php-sdk/commit/ffed915c3d3c295326060daed2c3ff72c80ebf3d))
* follow API spec 0.7.0, with list filters as lists and credentials kept out of dumps ([#278](https://github.com/withlakeview/lakeview-php-sdk/issues/278)) ([64c0a36](https://github.com/withlakeview/lakeview-php-sdk/commit/64c0a36e04796411f3ebc0a88f4c509f4f9df1f7))
* generate every method from the spec and keep one error type ([#277](https://github.com/withlakeview/lakeview-php-sdk/issues/277)) ([0ce32bb](https://github.com/withlakeview/lakeview-php-sdk/commit/0ce32bbefeabd27813835486cd0b623fca067325))

## [0.15.1](https://github.com/withlakeview/lakeview-php-sdk/compare/v0.15.0...v0.15.1) (2026-12-13)


### Features

* live events, registrations, Studio guest links and webhook kinds ([#262](https://github.com/withlakeview/lakeview-php-sdk/issues/262)) ([#263](https://github.com/withlakeview/lakeview-php-sdk/issues/263)) ([8e4808c](https://github.com/withlakeview/lakeview-php-sdk/commit/8e4808cdf00178c448014764763cf2b8dc2b4159))


### Bug Fixes

* join links and Studio guest links stay out of stack traces ([#264](https://github.com/withlakeview/lakeview-php-sdk/issues/264)) ([e102ab1](https://github.com/withlakeview/lakeview-php-sdk/commit/e102ab1307e5372be1eab3ccd6c528246c4c0eea))

## [0.15.0](https://github.com/withlakeview/lakeview-php-sdk/compare/v0.14.15...v0.15.0) (2026-12-12)


### ⚠ BREAKING CHANGES

* LivePlaybackData::fromJsonApi() throws MissingWireFieldException when the response has no `overflow`.

### Features

* ask for the HLS copy on live playback, and read overflow ([#258](https://github.com/withlakeview/lakeview-php-sdk/issues/258)) ([4e81bd3](https://github.com/withlakeview/lakeview-php-sdk/commit/4e81bd3b545202f71d589d2c0715fc211af41008))
* the PHP SDK joins the SDK hub ([#260](https://github.com/withlakeview/lakeview-php-sdk/issues/260)) ([37d3427](https://github.com/withlakeview/lakeview-php-sdk/commit/37d342794aa7e53153c32271dba66683091e4415))

## [0.14.15](https://github.com/withlakeview/lakeview-php-sdk/compare/v0.14.14...v0.14.15) (2026-12-11)


### Features

* get a test account key with php artisan lakeview:test-account ([#256](https://github.com/withlakeview/lakeview-php-sdk/issues/256)) ([2d6635a](https://github.com/withlakeview/lakeview-php-sdk/commit/2d6635ad99973fa71c7f5d086dc41b7dde8868b6))

## [0.14.14](https://github.com/withlakeview/lakeview-php-sdk/compare/v0.14.13...v0.14.14) (2026-12-11)


### Documentation

* rewrite the README for a public reader ([#251](https://github.com/withlakeview/lakeview-php-sdk/issues/251)) ([def4d2f](https://github.com/withlakeview/lakeview-php-sdk/commit/def4d2f06df50a22bde8a05a507c142a26e69832))

## [0.14.13](https://github.com/sidis405/lakeview-php-sdk/compare/v0.14.12...v0.14.13) (2026-12-10)


### Features

* HlsLinkData carries plays and lastPlayedAt ([#248](https://github.com/sidis405/lakeview-php-sdk/issues/248)) ([f7d01bd](https://github.com/sidis405/lakeview-php-sdk/commit/f7d01bd3fb36ea649994db50a0a15ea280bcb868))

## [0.14.12](https://github.com/sidis405/lakeview-php-sdk/compare/v0.14.11...v0.14.12) (2026-12-10)


### Features

* playlists and HLS links on ScreeningsResource ([#246](https://github.com/sidis405/lakeview-php-sdk/issues/246)) ([dbb8399](https://github.com/sidis405/lakeview-php-sdk/commit/dbb8399c9368b5dc43de8bef697f93161022cedf))

## [0.14.11](https://github.com/sidis405/lakeview-php-sdk/compare/v0.14.10...v0.14.11) (2026-12-10)


### Features

* video pages take several origins and a folder with its subfolders and say how many are ready; folder lists carry their video counts ([#244](https://github.com/sidis405/lakeview-php-sdk/issues/244)) ([262f5bc](https://github.com/sidis405/lakeview-php-sdk/commit/262f5bc6be65dccd19fabffd9785d6f6672c0de9))

## [0.14.10](https://github.com/sidis405/lakeview-php-sdk/compare/v0.14.9...v0.14.10) (2026-12-10)


### Features

* Screenings resource, one-page video reads and video thumbnails ([#242](https://github.com/sidis405/lakeview-php-sdk/issues/242)) ([89cdab7](https://github.com/sidis405/lakeview-php-sdk/commit/89cdab7758d344ce0dbe6f05c815faa32a7812a1))

## [0.14.9](https://github.com/sidis405/lakeview-php-sdk/compare/v0.14.8...v0.14.9) (2026-12-07)


### Features

* say a live stream gets no recording ([#240](https://github.com/sidis405/lakeview-php-sdk/issues/240)) ([a2765f0](https://github.com/sidis405/lakeview-php-sdk/commit/a2765f063d58f925838907a3c6fe16404fe4dc32)), refs [#239](https://github.com/sidis405/lakeview-php-sdk/issues/239)

## [0.14.8](https://github.com/sidis405/lakeview-php-sdk/compare/v0.14.7...v0.14.8) (2026-12-07)


### Features

* link a live stream's recording, plan a stream's length and name the retranscribe language ([#236](https://github.com/sidis405/lakeview-php-sdk/issues/236)) ([85b8878](https://github.com/sidis405/lakeview-php-sdk/commit/85b8878bed3fb3327f07b6c6fe879462362dcf03))


### Bug Fixes

* give up on an unreachable Lakeview instead of waiting out PHP's limit ([#237](https://github.com/sidis405/lakeview-php-sdk/issues/237)) ([06e5322](https://github.com/sidis405/lakeview-php-sdk/commit/06e5322e63baf7ab2a90ca2df186a355266ea107))

## [0.14.7](https://github.com/sidis405/lakeview-php-sdk/compare/v0.14.6...v0.14.7) (2026-12-05)


### Features

* public link methods and guzzle 8 support ([#231](https://github.com/sidis405/lakeview-php-sdk/issues/231)) ([b12b21a](https://github.com/sidis405/lakeview-php-sdk/commit/b12b21ac75e823a546957bc2d5ed3c122bb95d6f))
* read a live stream's viewer count, update its scheduled start and transcribe a Video again ([#232](https://github.com/sidis405/lakeview-php-sdk/issues/232)) ([e8ce8c4](https://github.com/sidis405/lakeview-php-sdk/commit/e8ce8c43ea952107555409e0e8993dcd1c98f75f))

## [0.14.6](https://github.com/sidis405/lakeview-php-sdk/compare/v0.14.5...v0.14.6) (2026-12-03)


### Features

* set your own Idempotency-Key on a live stream reserve ([#227](https://github.com/sidis405/lakeview-php-sdk/issues/227)) ([c1ca97c](https://github.com/sidis405/lakeview-php-sdk/commit/c1ca97ca8a80c7afbaa1559f2291e5f49cc2a409))

## [0.14.5](https://github.com/sidis405/lakeview-php-sdk/compare/v0.14.4...v0.14.5) (2026-12-03)


### Features

* manage tags and read, correct, and export transcripts ([#225](https://github.com/sidis405/lakeview-php-sdk/issues/225)) ([4ea3653](https://github.com/sidis405/lakeview-php-sdk/commit/4ea36537c747b441830f0f2c0124eaa7fece4870))

## [0.14.4](https://github.com/sidis405/lakeview-php-sdk/compare/v0.14.3...v0.14.4) (2026-12-03)


### Features

* replace a Video's chapters, transcribe a Video anyway, and read an Import's Videos and failures ([#223](https://github.com/sidis405/lakeview-php-sdk/issues/223)) ([c126ab3](https://github.com/sidis405/lakeview-php-sdk/commit/c126ab38bec4e184a952fd2c0351d7f48f13a6cd))

## [0.14.3](https://github.com/sidis405/lakeview-php-sdk/compare/v0.14.2...v0.14.3) (2026-12-03)


### Features

* usage meters carry their unit, and live playback names the viewer past the realtime limit ([#221](https://github.com/sidis405/lakeview-php-sdk/issues/221)) ([5b1373f](https://github.com/sidis405/lakeview-php-sdk/commit/5b1373f0bf43568fbe8d6bab222f0a202426d856))


### Documentation

* a full realtime stream means people watching now, so ask again after a minute ([#220](https://github.com/sidis405/lakeview-php-sdk/issues/220)) ([50e7a82](https://github.com/sidis405/lakeview-php-sdk/commit/50e7a82c06a83c5d9f5999ba4672662b9fac88bc))

## [0.14.2](https://github.com/sidis405/lakeview-php-sdk/compare/v0.14.1...v0.14.2) (2026-12-03)


### Features

* uploads()-&gt;start() guesses video/mp2t for a .ts file ([#218](https://github.com/sidis405/lakeview-php-sdk/issues/218)) ([7b47bca](https://github.com/sidis405/lakeview-php-sdk/commit/7b47bcaeee6f3ebe1db267e70c2374803aa72af6))


### Documentation

* a Studio reserve must send dvr_mode false ([#217](https://github.com/sidis405/lakeview-php-sdk/issues/217)) ([d8719e4](https://github.com/sidis405/lakeview-php-sdk/commit/d8719e49ce2a518194b17195fb87d565255572a7))

## [0.14.1](https://github.com/sidis405/lakeview-php-sdk/compare/v0.14.0...v0.14.1) (2026-12-03)


### Features

* reserve() takes source studio for a Shorelive Studio stream on the realtime tier ([#215](https://github.com/sidis405/lakeview-php-sdk/issues/215)) ([b34e052](https://github.com/sidis405/lakeview-php-sdk/commit/b34e0527de159558230358651bdd4d089b74540c))


### Bug Fixes

* create a missing destination folder before downloading an export ([#214](https://github.com/sidis405/lakeview-php-sdk/issues/214)) ([dbd2860](https://github.com/sidis405/lakeview-php-sdk/commit/dbd28602fb1f882d9ca8013fc0754a4581bda950))
* read a page-numbered list again when rows are deleted between pages ([#208](https://github.com/sidis405/lakeview-php-sdk/issues/208)) ([eb761c1](https://github.com/sidis405/lakeview-php-sdk/commit/eb761c13cf1c861f64720aaa7f3ae2e78c17d801))

## [0.14.0](https://github.com/sidis405/lakeview-php-sdk/compare/v0.13.1...v0.14.0) (2026-12-01)


### ⚠ BREAKING CHANGES

* LivePlaybackData has a required `full` constructor parameter after `playable`, and `fromJsonApi()` throws MissingWireFieldException when the response has no `full`. A paged or cursor list throws MissingFieldException when a page has no `meta.last_page` or `meta.next_cursor`, instead of returning the items read so far.
* Typed results and renamed reads:
    - `videos()->viewers()` and `videos()->totals()` move to `stats()->viewers()` and `stats()->totals()`.
    - `stats()->daily()` is `stats()->dailyRows()` and `stats()->liveDaily()` is `stats()->liveRows()`.
    - `operations()->get()` is `operations()->track()` (it still sends nothing).
    - `folders()->list()` takes no argument and returns every folder; `folders()->topLevel()` and `folders()->inside($parentId)` replace `list(null)` and `list($id)`.
    - `team()->updateOverageBudget()` is `team()->updateOverageBudgetCents()`.
    - `Lakeview::capabilities()` returns a `CapabilitiesResource`; `capabilities()->list()` returns `list<CapabilityData>` instead of the raw response.
    - Typed results instead of arrays: `PlaybackData::$captions` (`CaptionData`), `PlaybackData::$audioTracks` (`PlaybackAudioTrackData`), `UsageStatsData::$meters` (`UsageMeterData`), `UsageStatsData::$budget` (`UsageBudgetData`), `LiveStreamData::$bridge` (`LiveBridgeData`), `DuplicateContentData::$video` (`DuplicateVideoData`), `FieldSchemaData::$fields` (`SchemaFieldData`), `VideoTotalsData::$live` (`LiveViewingTotalsData`), `$onDemand` and `$whole` (`ViewingTotalsData`). Their properties are camelCase.
    - `MissingFieldException` extends `LakeviewRequestException`, is built from the response and has `retryable` false; `->dto()` on an error response now throws that response's typed exception. A DTO built by hand with `fromJsonApi()` or `fromArray()` throws `MissingWireFieldException` instead, as it has no response.
    - The SDK requires Laravel 13 (`illuminate/*` `^13.0`).
    - `ReadsVideoStats` is gone.
* The SDK follows the wire of Lakeview's cleanup:
    - `team()->updateOverageBudget()` takes whole cents (`?int $budgetCents`), no longer dollars, and sends `PUT /team/overage-budget` with `budget_cents`; null still clears the budget. An integer meant as dollars now sets a budget 100 times smaller: a $500 budget is `50_000`.
    - `SpendBudgetExceededException` is now `OverageBudgetExceededException`, for the error code `overage_budget_exceeded`.
    - `CostEnvelopeData::$actualCost` is removed; the API no longer sends `actual_cost`.
    - `liveStreams()->playback()` no longer takes `$sessionRef`, and `LivePlaybackData::$sessionRef` is removed.
    - `WebhookEvent::MODERATION_APPROVED`, `MODERATION_REJECTED`, `SYNC_COMPLETED` and `SYNC_FAILED` are removed; the API no longer accepts them.
    - An exception's `retryable` and `category` are the server's `meta.retryable` and `meta.category`, no longer the SDK's own table. A body without `meta.retryable` is retryable only on a 429 or a 5xx, the same rule the connector retries by. `ApiExceptionFactory::retryable()` returns `bool`, not `?bool`.
    - A response that leaves out, or sends as null, a field the spec always sends throws `MissingFieldException` instead of reading as `''`, `0`, `false` or null. These DTO properties are no longer nullable: `ApiTokenData` `name`, `createdAt`; `FolderData`, `UploadSessionData` `createdAt`, `updatedAt`; `FolderShareLinkData`, `WatchLinkData`, `WebhookDeadLetterData`, `WebhookDeliveryAttemptData` `createdAt`; `WebhookEndpointData` `createdAt`, `updatedAt`; `ImportData` `rollupTotal`, `rollupLanded`, `rollupFailed`, `rollupSkipped`; `LiveStreamData` `createdAt`, `updatedAt`, `dvrMode`, `feedConnected`, `feederKind`, `latencyTier`, `recordingPending`, `watchUrl`; `PlaybackData` `token`; `StorageStatsData` `levelBytes`, `ledgerBytes`, `driftBytes`, `inSync`; `UsageStatsData` `budget`, `liveStreaming`; `VideoData` `createdAt`, `updatedAt`.
    - `LivePlaybackData`'s constructor requires `transcript` (no default).
    - An Export's failure is read as the `{class, reason}` the API sends; the SDK no longer rewrites a plain-string error.

### Features

* live playback says when a realtime stream is full, and a paged list throws on a page without its paging field ([#205](https://github.com/sidis405/lakeview-php-sdk/issues/205)) ([3033ff2](https://github.com/sidis405/lakeview-php-sdk/commit/3033ff2b63a8839db89d5fc09adaf1576a3fe7cd))
* sync the spec with Lakeview's cleanup wire and require what it always sends ([#203](https://github.com/sidis405/lakeview-php-sdk/issues/203)) ([9036846](https://github.com/sidis405/lakeview-php-sdk/commit/903684674b482ab63753e29d252c7fa24c28ccfc))
* typed results, stats reads on stats(), and MissingFieldException as a request exception ([#204](https://github.com/sidis405/lakeview-php-sdk/issues/204)) ([8b1cfb4](https://github.com/sidis405/lakeview-php-sdk/commit/8b1cfb487d856c3d0f4c4ac4063cbc315c30683b))


### Bug Fixes

* a list throws rather than page without end on an empty or repeated cursor or an empty page ([#206](https://github.com/sidis405/lakeview-php-sdk/issues/206)) ([fc3e993](https://github.com/sidis405/lakeview-php-sdk/commit/fc3e9937100902437f02c5c806f450223ce3c5be))

## [0.13.1](https://github.com/sidis405/lakeview-php-sdk/compare/v0.13.0...v0.13.1) (2026-11-27)


### Features

* manage team embed origins and read Video stats ([#201](https://github.com/sidis405/lakeview-php-sdk/issues/201)) ([a4b0247](https://github.com/sidis405/lakeview-php-sdk/commit/a4b0247b5beddc0ed4c2bbc24c48746f4db0652c))

## [0.13.0](https://github.com/sidis405/lakeview-php-sdk/compare/v0.12.0...v0.13.0) (2026-11-25)


### ⚠ BREAKING CHANGES

* three changes for callers.
    - `RestreamDestinationData::$keySet` is removed. It was always true; drop any read of it.
    - `liveStreams()->list()` now asks the server for every page and returns all live streams, so one call can make several requests. The return type is still `list<LiveStreamData>`.
    - A 409 with the `conflict` code now raises `ConflictException`, and a 415 or 419 with the `request_rejected` code raises `RequestRejectedException`. Both extend `InvalidRequestException`; neither is a `ValidationFailedException` or an `UnknownApiException` any more.

### Features

* live stream custom fields, a paged live stream list, and two new exceptions ([#197](https://github.com/sidis405/lakeview-php-sdk/issues/197)) ([52b8182](https://github.com/sidis405/lakeview-php-sdk/commit/52b81821c909f9ca24f1225ebc97ecda6af91067))

## [0.12.0](https://github.com/sidis405/lakeview-php-sdk/compare/v0.11.0...v0.12.0) (2026-11-24)


### ⚠ BREAKING CHANGES

* the SDK says team, not account, and follows three Lakeview changes. `Lakeview::account()` is `Lakeview::team()`. `AccountResource` is `TeamResource`. `AccountOverageBudgetData` is `TeamOverageBudgetData` and `AccountEmbedOriginsData` is `TeamEmbedOriginsData`. The `Requests\Account` namespace is `Requests\Team`, and `GetAccountEmbedOriginsRequest`, `GetAccountOverageBudgetRequest`, `GetAccountStorageRequest`, `GetAccountUsageRequest` and `UpdateAccountOverageBudgetRequest` are `GetTeamEmbedOriginsRequest`, `GetTeamOverageBudgetRequest`, `GetTeamStorageRequest`, `GetTeamUsageRequest` and `UpdateTeamOverageBudgetRequest`. Every request that called an `/account/` path calls the `/team/` path. `Lakeview::stats()->daily()` calls `GET /daily-rows`, not `GET /stats/daily`. `VideoData` has two new required constructor arguments, `$origin` and `$liveStreamId`, after `$status`; code that builds a VideoData by position or without them must pass them.

### Features

* team paths, Live Rows and Video origin ([#195](https://github.com/sidis405/lakeview-php-sdk/issues/195)) ([dc46cb0](https://github.com/sidis405/lakeview-php-sdk/commit/dc46cb0f776a9403d2fa3f306fbbb385b43aea51))

## [0.11.0](https://github.com/sidis405/lakeview-php-sdk/compare/v0.10.0...v0.11.0) (2026-11-24)


### ⚠ BREAKING CHANGES

* DailyStatData is DailyRowData and ListDailyStatsRequest is ListDailyRowsRequest. Nine DTO constructors have no defaults, and `$teamId` is an int on eight DTOs. `CreatedByData::fromAttributes()` is removed (use `fromArray()`), and `RestreamDestinationData::fromAttributes()` is removed (use `fromJsonApi()` or `fromEmbedded()`). `$destinationId` is `$restreamDestinationId` on ChangeRestreamDestinationRequest, RemoveRestreamDestinationRequest and the LiveStreamsResource methods. `ExportVideoData::$title` is a string. `OperationData::$status`, `OperationFailedException::$status` and `OperationTimedOutException::$lastStatus` are an OperationStatus enum, not a string (`toArray()` still gives the string). An Operation with a status the SDK does not know throws UnexpectedOperationStatusException. A Retry-After or `poll_after_seconds` below one second waits one second. `UploadPlan::$partSize` and `UploadPlan::$totalParts` are removed (read them from `$plan->session`). `uploadParts()` throws InvalidArgumentException when the file is not the size its Upload Session was started for, and a storage PUT without an ETag throws StoragePutException. `GetExportRequest::createDtoFromResponse()` returns ExportPoll (the Operation plus its manifest), not OperationData, and a succeeded Export without a manifest throws ExportManifestMissingException. ListVideosRequest, ListFoldersRequest and ListDailyRowsRequest take their filters in the constructor; callers no longer add query parameters. `VideoData::$fieldMismatches` and `LiveStreamData::$fieldMismatches` are `$notMatchingFields`, and `videos()->list(fieldMismatches:)` is `notMatchingFields:`; they read and send Lakeview's `not_matching_fields`.

### Features

* SDK cleanup, Operation status enum and not matching fields ([#191](https://github.com/sidis405/lakeview-php-sdk/issues/191)) ([e1fec1f](https://github.com/sidis405/lakeview-php-sdk/commit/e1fec1f6865a5c481778a9dca88cfdbdafc802ec))

## [0.10.0](https://github.com/sidis405/lakeview-php-sdk/compare/v0.9.0...v0.10.0) (2026-11-24)


### ⚠ BREAKING CHANGES

* videos()->tags() returns list<TagData> instead of list<string>; read the tag from TagData::$name.
* CreateApiTokenRequest, ApiTokensResource::create() and ApiTokenData::$plainTextToken are removed. Create API keys in the dashboard. Claude-Session: https://claude.ai/code/session_01AdVRVYPKhvuXGUWCYyWcvH

### Features

* custom fields on videos, live streams and daily rows, and fieldSchemas() ([#189](https://github.com/sidis405/lakeview-php-sdk/issues/189)) ([1e16ef3](https://github.com/sidis405/lakeview-php-sdk/commit/1e16ef3d61a2275b07dc62936f46e6f9f9bf8192))
* team_id and created_by on resource DTOs; drop API token creation ([#188](https://github.com/sidis405/lakeview-php-sdk/issues/188)) ([55b13ed](https://github.com/sidis405/lakeview-php-sdk/commit/55b13ed3339d7094bb909c9bd7c8186948c9b192))

## [0.9.0](https://github.com/sidis405/lakeview-php-sdk/compare/v0.8.1...v0.9.0) (2026-11-24)


### ⚠ BREAKING CHANGES

* meeting() bookings must send in_english (bool); Lakeview refuses a booking without it.

### Features

* document restream_from on the meeting booking payload ([#180](https://github.com/sidis405/lakeview-php-sdk/issues/180)) ([22e9b70](https://github.com/sidis405/lakeview-php-sdk/commit/22e9b70b4e1c2be4d83cd5a861c276cf1a20c04d))
* document screen_share on the meeting booking payload ([#182](https://github.com/sidis405/lakeview-php-sdk/issues/182)) ([68d1042](https://github.com/sidis405/lakeview-php-sdk/commit/68d1042147b215b4801c30e23fd022cd6849c787))
* require in_english on the meeting booking payload ([#184](https://github.com/sidis405/lakeview-php-sdk/issues/184)) ([2f6e822](https://github.com/sidis405/lakeview-php-sdk/commit/2f6e822ba40902c23dbf9092a08e4bcef1208ed6))


### Refactors

* one place for the storage retry rule, void sends, payload bodies and the resource reader ([#176](https://github.com/sidis405/lakeview-php-sdk/issues/176)) ([740f943](https://github.com/sidis405/lakeview-php-sdk/commit/740f943a75fd6b23c07eff0b98c070aadd96a39d)), refs [#172](https://github.com/sidis405/lakeview-php-sdk/issues/172)
* remove guards for states that cannot happen and share the cursor paging loop ([#177](https://github.com/sidis405/lakeview-php-sdk/issues/177)) ([6dfad13](https://github.com/sidis405/lakeview-php-sdk/commit/6dfad1392407caf03c044e03580dbfde15939824)), refs [#173](https://github.com/sidis405/lakeview-php-sdk/issues/173)


### Documentation

* show every public resource method in the Boost skill and point at lakeview's glossary ([#178](https://github.com/sidis405/lakeview-php-sdk/issues/178)) ([f6da6c6](https://github.com/sidis405/lakeview-php-sdk/commit/f6da6c6998c2b0b67049dce41efa097a88f773eb)), refs [#174](https://github.com/sidis405/lakeview-php-sdk/issues/174)

## [0.8.1](https://github.com/sidis405/lakeview-php-sdk/compare/v0.8.0...v0.8.1) (2026-11-21)


### Features

* daily stats and restream destinations ([#170](https://github.com/sidis405/lakeview-php-sdk/issues/170)) ([691aeb5](https://github.com/sidis405/lakeview-php-sdk/commit/691aeb516d16db8c570925cfceab506dd86199dc))

## [0.8.0](https://github.com/sidis405/lakeview-php-sdk/compare/v0.7.8...v0.8.0) (2026-11-21)


### ⚠ BREAKING CHANGES

* Lakeview and LakeviewConnector no longer take tries and retryInterval, and config/lakeview-sdk.php no longer has a retry block.
* UnexpectedOperationStatusException is removed. Waiting on an operation keeps polling when a poll reports a status other than queued, running, succeeded, failed or cancelled.
* OperationData::isTransient() is removed.
* A maxPolls below one does not throw InvalidArgumentException.
* A storage PUT that answers with a blank ETag header does not throw StoragePutException.

### Refactors

* drop local-file checks that a real upload never hits ([#161](https://github.com/sidis405/lakeview-php-sdk/issues/161)) ([59a9a9d](https://github.com/sidis405/lakeview-php-sdk/commit/59a9a9dba3297a1166281e49b0b80c9017c4791c)), refs [#160](https://github.com/sidis405/lakeview-php-sdk/issues/160)
* drop the retry env knobs and the maxPolls check ([#165](https://github.com/sidis405/lakeview-php-sdk/issues/165)) ([7d4b6c1](https://github.com/sidis405/lakeview-php-sdk/commit/7d4b6c1ffb0a8a3da320750703fc4b6f1236976a)), refs [#164](https://github.com/sidis405/lakeview-php-sdk/issues/164)
* stop guarding against a server that breaks the API contract ([#159](https://github.com/sidis405/lakeview-php-sdk/issues/159)) ([4cd4307](https://github.com/sidis405/lakeview-php-sdk/commit/4cd43078c64c861ad4e1405069c2c4e7f3f1e4df)), refs [#158](https://github.com/sidis405/lakeview-php-sdk/issues/158)
* treat a trace id as blank only when trim() leaves nothing ([#163](https://github.com/sidis405/lakeview-php-sdk/issues/163)) ([2b19a87](https://github.com/sidis405/lakeview-php-sdk/commit/2b19a87cc2e2603e07d2649df0dcaa8c09f6ff50)), refs [#162](https://github.com/sidis405/lakeview-php-sdk/issues/162)

## [0.7.8](https://github.com/sidis405/lakeview-php-sdk/compare/v0.7.7...v0.7.8) (2026-11-21)


### Refactors

* one wire-attribute reader for every DTO and the error factory ([#154](https://github.com/sidis405/lakeview-php-sdk/issues/154)) ([91d4c81](https://github.com/sidis405/lakeview-php-sdk/commit/91d4c81e763060ffc7492057aa8fd3acbc4a2e94)), refs [#150](https://github.com/sidis405/lakeview-php-sdk/issues/150)
* oneFrom() beside listFrom() for the single-item requests ([#155](https://github.com/sidis405/lakeview-php-sdk/issues/155)) ([f1f8dfa](https://github.com/sidis405/lakeview-php-sdk/commit/f1f8dfacca05e4d9854582821453fbeae6a7807a)), refs [#151](https://github.com/sidis405/lakeview-php-sdk/issues/151)

## [0.7.7](https://github.com/sidis405/lakeview-php-sdk/compare/v0.7.6...v0.7.7) (2026-11-21)


### Features

* get a host-preview grant for a live stream ([#147](https://github.com/sidis405/lakeview-php-sdk/issues/147)) ([786e937](https://github.com/sidis405/lakeview-php-sdk/commit/786e9379bf5e32ad1eeb3ecfb9d586381796020f))

## [0.7.6](https://github.com/sidis405/lakeview-php-sdk/compare/v0.7.5...v0.7.6) (2026-11-21)


### Features

* filter the video list by tags ([#140](https://github.com/sidis405/lakeview-php-sdk/issues/140)) ([37eaece](https://github.com/sidis405/lakeview-php-sdk/commit/37eaecef85a165eba824733f0e4839c73f37d38b)), closes [#133](https://github.com/sidis405/lakeview-php-sdk/issues/133)

## [0.7.5](https://github.com/sidis405/lakeview-php-sdk/compare/v0.7.4...v0.7.5) (2026-11-21)


### Documentation

* describe playback URLs on the viewing address ([#138](https://github.com/sidis405/lakeview-php-sdk/issues/138)) ([1900fce](https://github.com/sidis405/lakeview-php-sdk/commit/1900fce10a77ef0e8a05811c655564a9fdde1b7f)), closes [#129](https://github.com/sidis405/lakeview-php-sdk/issues/129)

## [0.7.4](https://github.com/sidis405/lakeview-php-sdk/compare/v0.7.3...v0.7.4) (2026-11-21)


### Bug Fixes

* document 20-minute playback tokens ([#136](https://github.com/sidis405/lakeview-php-sdk/issues/136)) ([2182e8c](https://github.com/sidis405/lakeview-php-sdk/commit/2182e8c1bf594e8936746030e7ecf886c0fb3599)), closes [#128](https://github.com/sidis405/lakeview-php-sdk/issues/128)

## [0.7.3](https://github.com/sidis405/lakeview-php-sdk/compare/v0.7.2...v0.7.3) (2026-11-21)


### Features

* list the account's tags and read each video's tags ([#134](https://github.com/sidis405/lakeview-php-sdk/issues/134)) ([082e359](https://github.com/sidis405/lakeview-php-sdk/commit/082e359a643288209c5f7960409dac7e720eeec6)), closes [#132](https://github.com/sidis405/lakeview-php-sdk/issues/132)

## [0.7.2](https://github.com/sidis405/lakeview-php-sdk/compare/v0.7.1...v0.7.2) (2026-11-19)


### Bug Fixes

* throw ServiceUnavailableException for service_unavailable ([#121](https://github.com/sidis405/lakeview-php-sdk/issues/121)) ([d0fbb45](https://github.com/sidis405/lakeview-php-sdk/commit/d0fbb45b5c534934f3abe6b489ea0854fe087c26))

## [0.7.1](https://github.com/sidis405/lakeview-php-sdk/compare/v0.7.0...v0.7.1) (2026-11-19)


### Bug Fixes

* say the Playback Token lasts 6 hours by default ([#117](https://github.com/sidis405/lakeview-php-sdk/issues/117)) ([f0a3696](https://github.com/sidis405/lakeview-php-sdk/commit/f0a3696d7256ca2086493768639f54bf37abae07))

## [0.7.0](https://github.com/sidis405/lakeview-php-sdk/compare/v0.6.4...v0.7.0) (2026-11-19)


### ⚠ BREAKING CHANGES

* the SDK now requires PHP 8.5.

### Chores

* make PHP 8.5 the minimum version ([#113](https://github.com/sidis405/lakeview-php-sdk/issues/113)) ([dde4c3d](https://github.com/sidis405/lakeview-php-sdk/commit/dde4c3de9ee72f9181e750ef8d991b63fac3546f)), closes [#103](https://github.com/sidis405/lakeview-php-sdk/issues/103)

## [0.6.4](https://github.com/sidis405/lakeview-php-sdk/compare/v0.6.3...v0.6.4) (2026-11-19)


### Bug Fixes

* mint a Trace Id when Context holds a trace_id of only Unicode spaces ([#111](https://github.com/sidis405/lakeview-php-sdk/issues/111)) ([777cb6c](https://github.com/sidis405/lakeview-php-sdk/commit/777cb6c0a7f2873ee4c516450da7603ba07faca8)), closes [#109](https://github.com/sidis405/lakeview-php-sdk/issues/109)

## [0.6.3](https://github.com/sidis405/lakeview-php-sdk/compare/v0.6.2...v0.6.3) (2026-11-19)


### Bug Fixes

* mint a Trace Id when Context holds a whitespace-only trace_id ([#108](https://github.com/sidis405/lakeview-php-sdk/issues/108)) ([91f8768](https://github.com/sidis405/lakeview-php-sdk/commit/91f8768c3d2f051794aa8da770d68d7a6511c587))

## [0.6.2](https://github.com/sidis405/lakeview-php-sdk/compare/v0.6.1...v0.6.2) (2026-11-19)


### Bug Fixes

* mint a Trace Id when Context holds an empty or non-string trace_id ([#104](https://github.com/sidis405/lakeview-php-sdk/issues/104)) ([e2d0abb](https://github.com/sidis405/lakeview-php-sdk/commit/e2d0abbdd57e65c2e921be154b82b2b9b9488b35))

## [0.6.1](https://github.com/sidis405/lakeview-php-sdk/compare/v0.6.0...v0.6.1) (2026-11-19)


### Features

* send the caller's Trace Id as X-Trace-Id on every request ([#95](https://github.com/sidis405/lakeview-php-sdk/issues/95)) ([651b79a](https://github.com/sidis405/lakeview-php-sdk/commit/651b79acbc2bd1a20dc329acb740f8334ca9955d))

## [0.6.0](https://github.com/sidis405/lakeview-php-sdk/compare/v0.5.6...v0.6.0) (2026-11-19)


### ⚠ BREAKING CHANGES

* `videos()->replaceSource()` now needs the new file's upload session id and its parts (`replaceSource($videoId, $uploadSessionId, $parts, $sourceMetadata = [])`); Lakeview rejects a replace-source call without them.

### Features

* sync with the current Lakeview spec ([#90](https://github.com/sidis405/lakeview-php-sdk/issues/90)) ([5b505b8](https://github.com/sidis405/lakeview-php-sdk/commit/5b505b89899a359cc8352fcfc1c679ce9c1fbfcc))

## [0.5.6](https://github.com/sidis405/lakeview-php-sdk/compare/v0.5.5...v0.5.6) (2026-11-16)


### Features

* list videos, and create and revoke watch and folder share links ([#87](https://github.com/sidis405/lakeview-php-sdk/issues/87)) ([6ee0322](https://github.com/sidis405/lakeview-php-sdk/commit/6ee0322e6d9dd9553b72dab0e72e41ab889f51ea))

## [0.5.5](https://github.com/sidis405/lakeview-php-sdk/compare/v0.5.4...v0.5.5) (2026-11-16)


### Features

* folders resource and moving videos into folders ([#85](https://github.com/sidis405/lakeview-php-sdk/issues/85)) ([f0778ef](https://github.com/sidis405/lakeview-php-sdk/commit/f0778efa459a9b7c61adc161c13e345e321e0ac5))

## [0.5.4](https://github.com/sidis405/lakeview-php-sdk/compare/v0.5.3...v0.5.4) (2026-11-16)


### Features

* expose the cost estimate from meta.cost on typed exceptions ([#83](https://github.com/sidis405/lakeview-php-sdk/issues/83)) ([dd1cc0d](https://github.com/sidis405/lakeview-php-sdk/commit/dd1cc0d0469995df89db34d5f88d6ee109a3bba0))

## [0.5.3](https://github.com/sidis405/lakeview-php-sdk/compare/v0.5.2...v0.5.3) (2026-11-16)


### Features

* add SpendBudgetExceededException for the spend_budget_exceeded error ([#81](https://github.com/sidis405/lakeview-php-sdk/issues/81)) ([16ee177](https://github.com/sidis405/lakeview-php-sdk/commit/16ee177de7d73db66be49e25d57a234c27fadc5e))

## [0.5.2](https://github.com/sidis405/lakeview-php-sdk/compare/v0.5.1...v0.5.2) (2026-11-16)


### Features

* add LiveDisabledException for the live_disabled error ([#79](https://github.com/sidis405/lakeview-php-sdk/issues/79)) ([fbe142a](https://github.com/sidis405/lakeview-php-sdk/commit/fbe142a442b72931e9c96b4095e2a3f369402586))

## [0.5.1](https://github.com/sidis405/lakeview-php-sdk/compare/v0.5.0...v0.5.1) (2026-11-15)


### Bug Fixes

* give the signoff step its pushed refs whichever worktree last synced the hook ([#68](https://github.com/sidis405/lakeview-php-sdk/issues/68)) ([c778657](https://github.com/sidis405/lakeview-php-sdk/commit/c77865777b8e9907cd5f550ab7a9747017ff5db9))


### Refactors

* and docs: have visible changelog sections, so release-please ([8876e93](https://github.com/sidis405/lakeview-php-sdk/commit/8876e935b6f77497d45858a032e23e32b9b74c90))

## [0.5.0](https://github.com/sidis405/lakeview-php-sdk/compare/v0.4.5...v0.5.0) (2026-11-15)


### ⚠ BREAKING CHANGES

* **List endpoints return `list<T>`; `PaginatedCollection` is removed.** `videos()->renditions()`, `assets()->forVideo()`, `liveStreams()->list()`, `apiTokens()->list()`, `webhookEndpoints()->list()`, `deadLetters()` and `deliveryAttempts()` now return a plain array. Upgrade: replace `$result->items` with `$result`, and drop any `PaginatedCollection` type hints.
* **`ExportManifestData::urlForKey()` is removed.** Upgrade: use `urlsByKey()[$key]`. A key dropped from a refetched manifest now fails at its turn without trying its stale URL.
* **`MultipartUploader::uploadParts()` loses its `$alreadyDone` parameter.** It reads the plan's `completedParts`. Upgrade: call `uploadParts($filePath, $plan, $onProgress)` and drop the old third argument.
* **The `StorageGetException` and `StoragePutException` constructors lose `?Throwable $previous`.** Upgrade: construct them as `new StorageGetException($message, $status)` and drop the trailing argument.
* **`UploadResult::$paused` and its `toArray()` key are removed.** A paused run has a null `$video`. Upgrade: replace `$result->paused` with `! $result->isComplete()`, and stop reading `paused` from `toArray()`.
* **`SearchResultData::$overage` is `?bool`, matching what the server sends. It was `?string`.** Upgrade: compare with `=== true` or `=== false` instead of string values. It is still null when the index is unavailable.

### Features

* plain lists, typed search overage and fewer moving parts ([#66](https://github.com/sidis405/lakeview-php-sdk/issues/66)) ([674d18f](https://github.com/sidis405/lakeview-php-sdk/commit/674d18f3f7f359aa5fb08d616dc13605828ef43b))

## [0.4.5](https://github.com/sidis405/lakeview-php-sdk/compare/v0.4.4...v0.4.5) (2026-11-15)


### Bug Fixes

* **exports:** share the Operation poll loop and reject maxPolls &lt; 1 before creating ([#64](https://github.com/sidis405/lakeview-php-sdk/issues/64)) ([af21ef4](https://github.com/sidis405/lakeview-php-sdk/commit/af21ef4dbb49178691d517034efe2513e0823ac6))

## [0.4.4](https://github.com/sidis405/lakeview-php-sdk/compare/v0.4.3...v0.4.4) (2026-11-15)


### Bug Fixes

* **storage:** download through a temp file and keep credentials out of traces ([#62](https://github.com/sidis405/lakeview-php-sdk/issues/62)) ([e50141e](https://github.com/sidis405/lakeview-php-sdk/commit/e50141ec7adcde866de0c4a4909c3a37a6ad5913))

## [0.4.3](https://github.com/sidis405/lakeview-php-sdk/compare/v0.4.2...v0.4.3) (2026-11-15)


### Bug Fixes

* **webhooks:** keep the create secret and verify against a secret list ([#60](https://github.com/sidis405/lakeview-php-sdk/issues/60)) ([df93467](https://github.com/sidis405/lakeview-php-sdk/commit/df934675435477f514d2efb60d4429f7830a440d))

## [0.4.2](https://github.com/sidis405/lakeview-php-sdk/compare/v0.4.1...v0.4.2) (2026-11-15)


### Bug Fixes

* keep a null bridge failure_reason as null ([#57](https://github.com/sidis405/lakeview-php-sdk/issues/57)) ([e665f0a](https://github.com/sidis405/lakeview-php-sdk/commit/e665f0a18a9d2d61b04690aba8c7d07aa3e699b8))

## [0.4.1](https://github.com/sidis405/lakeview-php-sdk/compare/v0.4.0...v0.4.1) (2026-11-15)


### Refactors

* sync the api/v1 spec and drop the old-spec workarounds ([#55](https://github.com/sidis405/lakeview-php-sdk/issues/55)) ([4b4510a](https://github.com/sidis405/lakeview-php-sdk/commit/4b4510ac153d1d2b1f43a189b4a59544a6287c1c))

## [0.4.0](https://github.com/sidis405/lakeview-php-sdk/compare/v0.3.5...v0.4.0) (2026-11-15)


### ⚠ BREAKING CHANGES

* Data, Request, exception, export, upload, HTTP, connector, facade and service-provider classes are final and can no longer be extended or mocked. DTOs are readonly classes. LakeviewConnector::getRequestException() returns Throwable, not ?Throwable.
* UploadOutcome and ExportPollResult are removed. MultipartUploader::uploadParts() returns the part list or null when paused, and GetExportRequest's DTO is OperationData.
* AuthenticationException, RateLimitException and ServerException are removed; catch UnauthenticatedException, RateLimitedException and ServerErrorException, which were their only subclasses.
* MultipartUploader and ExportDownloader no longer accept attempt or backoff arguments; UploadsResource and ExportsResource no longer accept an injected uploader or downloader; Operation's constructor no longer accepts a third $latest argument (use Operation::fromData()).
* The Sleeper, RealSleeper, StoragePutSender, StorageGetSender, GuzzleStoragePutSender and GuzzleStorageGetSender classes are removed, along with the constructor parameters that took them: Lakeview $sender/$getSender, LakeviewConnector $sleeper, Operation/Operation::fromData $sleeper, OperationsResource $sleeper, ExportsResource $getSender/$sleeper, UploadsResource and AudioTracksResource $sender, MultipartUploader $sender/$sleeper and ExportDownloader $sender/$sleeper. Fake storage transfers with

### Refactors

* drop constructor parameters that only tests set ([#48](https://github.com/sidis405/lakeview-php-sdk/issues/48)) ([c4c6555](https://github.com/sidis405/lakeview-php-sdk/commit/c4c655574a4f910410ea3f39adb588eb5e1d4b46))
* fake storage and waits with Laravel's Http and Sleep ([#45](https://github.com/sidis405/lakeview-php-sdk/issues/45)) ([80c3f1a](https://github.com/sidis405/lakeview-php-sdk/commit/80c3f1ad8899bd31fd32dbd3bd11e3b2894f1348))
* finalize concrete classes and enable Rector privatization ([#51](https://github.com/sidis405/lakeview-php-sdk/issues/51)) ([24c28a1](https://github.com/sidis405/lakeview-php-sdk/commit/24c28a1627be10186c30a365279e51d31778c61f))
* inline the carry-only upload and export poll results ([#50](https://github.com/sidis405/lakeview-php-sdk/issues/50)) ([399453a](https://github.com/sidis405/lakeview-php-sdk/commit/399453abe8a7d8a196984c1505962052b8cd8b7c))
* keep each error code's category on its exception class ([#49](https://github.com/sidis405/lakeview-php-sdk/issues/49)) ([e2c0fe6](https://github.com/sidis405/lakeview-php-sdk/commit/e2c0fe61329560a753f3a276402057795d08b329))
* keep storage transfers out of Http events and global middleware ([#47](https://github.com/sidis405/lakeview-php-sdk/issues/47)) ([cd47b62](https://github.com/sidis405/lakeview-php-sdk/commit/cd47b62a64c604dfc0e5750cf980e3c7d8f692b5))

## [0.3.5](https://github.com/sidis405/lakeview-php-sdk/compare/v0.3.4...v0.3.5) (2026-11-14)


### Refactors

* pacing rules live in one place ([#41](https://github.com/sidis405/lakeview-php-sdk/issues/41)) ([cc79d40](https://github.com/sidis405/lakeview-php-sdk/commit/cc79d409aa9baab18f7de11099124f697ebf033d))

## [0.3.4](https://github.com/sidis405/lakeview-php-sdk/compare/v0.3.3...v0.3.4) (2026-11-14)


### Refactors

* Operation::refresh() uses the typed send helper ([#38](https://github.com/sidis405/lakeview-php-sdk/issues/38)) ([1d28203](https://github.com/sidis405/lakeview-php-sdk/commit/1d2820369a2c99f944aac54f1d25b0b7eb6fd720))

## [0.3.3](https://github.com/sidis405/lakeview-php-sdk/compare/v0.3.2...v0.3.3) (2026-11-14)


### Refactors

* resource methods get their DTO through one typed send helper ([#35](https://github.com/sidis405/lakeview-php-sdk/issues/35)) ([f0ebf4c](https://github.com/sidis405/lakeview-php-sdk/commit/f0ebf4c22cdf200ac46a5d67c3316b1230d49b67)), closes [#34](https://github.com/sidis405/lakeview-php-sdk/issues/34)

## [0.3.2](https://github.com/sidis405/lakeview-php-sdk/compare/v0.3.1...v0.3.2) (2026-11-14)


### Features

* carry Operation status_reason; sync the spec from lakeview origin/main ([#32](https://github.com/sidis405/lakeview-php-sdk/issues/32)) ([624acc3](https://github.com/sidis405/lakeview-php-sdk/commit/624acc3217fe959df0bbade7b2dc34dbf2425583)), closes [#31](https://github.com/sidis405/lakeview-php-sdk/issues/31)

## [0.3.1](https://github.com/sidis405/lakeview-php-sdk/compare/v0.3.0...v0.3.1) (2026-11-14)


### Documentation

* cut the README to what a client needs; comments say why only ([#28](https://github.com/sidis405/lakeview-php-sdk/issues/28)) ([a5b4299](https://github.com/sidis405/lakeview-php-sdk/commit/a5b42998146c9b237ed95394f04037b76c670e31)), closes [#27](https://github.com/sidis405/lakeview-php-sdk/issues/27)

## [0.3.0](https://github.com/sidis405/lakeview-php-sdk/compare/v0.2.1...v0.3.0) (2026-11-14)


### ⚠ BREAKING CHANGES

* resource methods no longer throw \LogicException on a 4xx or 5xx response. Callers that catch \LogicException and unwrap getPrevious() must catch LakeviewRequestException (or a subclass) instead.

### Features

* add account()-&gt;embedOrigins() for the account's embed origins ([#25](https://github.com/sidis405/lakeview-php-sdk/issues/25)) ([4a146fe](https://github.com/sidis405/lakeview-php-sdk/commit/4a146fe74bf09fa3eecdd15d1136fa0b9e47b5b2))
* resource methods throw the typed Lakeview exception ([#23](https://github.com/sidis405/lakeview-php-sdk/issues/23)) ([7e5fa91](https://github.com/sidis405/lakeview-php-sdk/commit/7e5fa911c0c979b73260d7f4cfce8188a2ae2b91))
* wire the overage budget, asset update, audio track, duplicate check and caption translation requests ([#24](https://github.com/sidis405/lakeview-php-sdk/issues/24)) ([b59ab42](https://github.com/sidis405/lakeview-php-sdk/commit/b59ab424a3334f282fccfc1dab1b34f4204bca18))

## [0.2.1](https://github.com/sidis405/lakeview-php-sdk/compare/v0.2.0...v0.2.1) (2026-07-17)


### Features

* add typed live transcript playback data ([#17](https://github.com/sidis405/lakeview-php-sdk/issues/17)) ([9dc8a2a](https://github.com/sidis405/lakeview-php-sdk/commit/9dc8a2a6b240d3da6895ad05cc34ba55a9c80011))

## [0.2.0](https://github.com/sidis405/lakeview-php-sdk/compare/v0.1.1...v0.2.0) (2026-07-10)


### ⚠ BREAKING CHANGES

* Removed VideoData::$sourceFetchInProgress.

### Features

* live relay-mode surface (whep_url, recording_pending), drop source_fetch_in_progress ([beb7bcb](https://github.com/sidis405/lakeview-php-sdk/commit/beb7bcb70a07ec9d91f06046f052cfaa6a69c8c6))

## [0.1.1](https://github.com/sidis405/lakeview-php-sdk/compare/v0.1.0...v0.1.1) (2026-06-22)


### Features

* Boost-discoverable Lakeview SDK agent skill ([#853](https://github.com/sidis405/lakeview-php-sdk/issues/853)) ([#11](https://github.com/sidis405/lakeview-php-sdk/issues/11)) ([4adf9ae](https://github.com/sidis405/lakeview-php-sdk/commit/4adf9ae960cb6a9162ccf7ea6b69a2defcb2b746))
