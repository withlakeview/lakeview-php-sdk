<?php

declare(strict_types=1);

namespace Lakeview\Sdk;

/**
 * Every webhook event a webhook endpoint can subscribe to, as the spec names them.
 * Both restream events carry the live stream as `data`, and the destination's
 * `destination_id` and `reason` in `meta`.
 */
final class WebhookEvent
{
    public const string VIDEO_CREATED = 'video.created';

    public const string VIDEO_UPDATED = 'video.updated';

    public const string VIDEO_DELETED = 'video.deleted';

    public const string VIDEO_ARCHIVED = 'video.archived';

    public const string VIDEO_SOURCE_REPLACED = 'video.source.replaced';

    public const string UPLOAD_COMPLETED = 'upload.completed';

    public const string UPLOAD_FAILED = 'upload.failed';

    public const string PROCESSING_COMPLETED = 'processing.completed';

    public const string PROCESSING_PARTIAL = 'processing.partial';

    public const string PROCESSING_FAILED = 'processing.failed';

    public const string PROCESSING_STAGE_COMPLETED = 'processing.stage.completed';

    public const string PROCESSING_STAGE_FAILED = 'processing.stage.failed';

    public const string LIVESTREAM_CREATED = 'livestream.created';

    public const string LIVESTREAM_FEED_CONNECTED = 'livestream.feed_connected';

    public const string LIVESTREAM_WENT_LIVE = 'livestream.went_live';

    public const string LIVESTREAM_FEED_DISCONNECTED = 'livestream.feed_disconnected';

    public const string LIVESTREAM_FEED_RECONNECTED = 'livestream.feed_reconnected';

    public const string LIVESTREAM_ENDED = 'livestream.ended';

    public const string LIVESTREAM_CANCELLED = 'livestream.cancelled';

    public const string LIVESTREAM_ARCHIVED = 'livestream.archived';

    public const string LIVESTREAM_ARCHIVE_FAILED = 'livestream.archive_failed';

    public const string LIVESTREAM_BRIDGE_IN_CALL = 'livestream.bridge.in_call';

    public const string LIVESTREAM_BRIDGE_ADMISSION_DENIED = 'livestream.bridge.admission_denied';

    public const string LIVESTREAM_BRIDGE_REMOVED_FROM_CALL = 'livestream.bridge.removed_from_call';

    public const string LIVESTREAM_BRIDGE_NO_MEDIA = 'livestream.bridge.no_media';

    public const string LIVESTREAM_SCHEDULING_FAILED = 'livestream.scheduling_failed';

    public const string LIVESTREAM_RESTREAM_FAILED = 'livestream.restream_failed';

    public const string LIVESTREAM_RESTREAM_RECOVERED = 'livestream.restream_recovered';

    public const string SCREENING_STARTED = 'screening.started';

    public const string SCREENING_ENDED = 'screening.ended';

    public const string LIVE_EVENT_SCHEDULED = 'live_event.scheduled';

    public const string LIVE_EVENT_STARTED = 'live_event.started';

    public const string LIVE_EVENT_ENDED = 'live_event.ended';

    public const string LIVE_EVENT_CANCELLED = 'live_event.cancelled';

    public const string LIVE_EVENT_REPLAY_READY = 'live_event.replay_ready';

    public const string REGISTRATION_CREATED = 'registration.created';

    public const string OPERATION_SUCCEEDED = 'operation.succeeded';

    public const string OPERATION_FAILED = 'operation.failed';
}
