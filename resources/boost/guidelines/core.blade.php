@php
/** @var \Laravel\Boost\Install\GuidelineAssist $assist */
@endphp
# Lakeview SDK

Inject `Lakeview\Sdk\Lakeview` and call `$lakeview->{resource}()->{method}()`. The service provider wires the token and base URL from config.

Every failure is a `Lakeview\Sdk\LakeviewException`. Tell errors apart by `$exception->kind` (an API error code such as `rate_limited`, or `transport`, `missing_field`, `list_paging`, `storage`, `invalid_argument`).

Upload a file with `$lakeview->multipartUpload()->start($filePath)`. Before a large upload, `$lakeview->uploads()->createSessionDryRun([...])` returns what it would cost and starts nothing.

Calls such as `reprocess`, `retryFailed` and `replaceSource` return an `OperationData` at once. Read it again with `$lakeview->operations()->get($id)` until its `status` is final before treating the work as done.
