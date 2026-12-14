<?php

declare(strict_types=1);

use Lakeview\Sdk\Data\AudioTrackData;
use Lakeview\Sdk\Facades\Lakeview;
use Lakeview\Sdk\LakeviewConnector;
use Lakeview\Sdk\Requests\GetCapabilitiesRequest;
use Lakeview\Sdk\Requests\Videos\CreateAudioTrackUploadRequest;
use Lakeview\Sdk\Requests\Videos\FinalizeAudioTrackUploadRequest;
use Lakeview\Sdk\Requests\Videos\ListVideosRequest;
use Lakeview\Sdk\Tests\Support\OpenApiSpec;
use Saloon\Enums\Method;
use Saloon\Http\Faking\MockResponse;
use Saloon\Laravel\Facades\Saloon;

/**
 * What the resource methods written by hand send, and what the answers read by hand carry
 * beside a model's attributes. SpecTest holds everything else to the spec.
 */
dataset('hand-written methods', [
    'folders.list' => [fn (): mixed => Lakeview::folders()->list(), 'GET /folders'],
    'folders.topLevel' => [fn (): mixed => Lakeview::folders()->topLevel(), 'GET /folders', null, ['filter[parent_id]' => 'null']],
    'folders.inside' => [fn (): mixed => Lakeview::folders()->inside(7), 'GET /folders', null, ['filter[parent_id]' => '7']],
    'folders.move' => [fn (): mixed => Lakeview::folders()->move('fol-1', 7), 'PATCH /folders/fol-1/parent', ['parent_id' => 7]],
    'folders.move to the top' => [fn (): mixed => Lakeview::folders()->move('fol-1', null), 'PATCH /folders/fol-1/parent', ['parent_id' => null]],
    'imports.createFromUrl' => [fn (): mixed => Lakeview::imports()->createFromUrl('https://cdn.example.com/master.mp4'), 'POST /imports', ['url' => 'https://cdn.example.com/master.mp4']],
    'liveEvents.reschedule' => [fn (): mixed => Lakeview::liveEvents()->reschedule('le-1', '2026-03-01T10:00:00Z'), 'POST /live-events/le-1/reschedule', ['scheduled_start_at' => '2026-03-01T10:00:00Z']],
    'liveEvents.reschedule with a timezone' => [fn (): mixed => Lakeview::liveEvents()->reschedule('le-1', '2026-03-01T10:00:00Z', 'Europe/Tirane'), 'POST /live-events/le-1/reschedule', ['scheduled_start_at' => '2026-03-01T10:00:00Z', 'timezone' => 'Europe/Tirane']],
    'liveEvents.createRegistration' => [fn (): mixed => Lakeview::liveEvents()->createRegistration('le-1', 'Ada', 'Lovelace', 'ada@example.com'), 'POST /live-events/le-1/registrations', ['first_name' => 'Ada', 'last_name' => 'Lovelace', 'email' => 'ada@example.com']],
    'liveEvents.createRegistration without the email' => [fn (): mixed => Lakeview::liveEvents()->createRegistration('le-1', 'Ada', 'Lovelace', 'ada@example.com', notify: false), 'POST /live-events/le-1/registrations', ['first_name' => 'Ada', 'last_name' => 'Lovelace', 'email' => 'ada@example.com', 'notify' => false]],
    'liveStreams.updateScheduledStart' => [fn (): mixed => Lakeview::liveStreams()->updateScheduledStart('ls-1', '2026-03-01T10:00:00Z'), 'PUT /live-streams/ls-1/scheduled-start', ['scheduled_start_at' => '2026-03-01T10:00:00Z']],
    'liveStreams.updateScheduledStart with a length' => [fn (): mixed => Lakeview::liveStreams()->updateScheduledStart('ls-1', null, 45), 'PUT /live-streams/ls-1/scheduled-start', ['scheduled_start_at' => null, 'planned_minutes' => 45]],
    'liveStreams.linkRecording' => [fn (): mixed => Lakeview::liveStreams()->linkRecording('ls-1', 'vid-1'), 'PUT /live-streams/ls-1/recording', ['video_id' => 'vid-1']],
    'screenings.revokeHlsLink' => [fn (): mixed => Lakeview::screenings()->revokeHlsLink('link-1'), 'DELETE /watch-links/link-1'],
    'search.query' => [fn (): mixed => Lakeview::search()->query('webinar', ['folder_id' => 7]), 'GET /search', null, ['q' => 'webinar', 'folder_id' => 7]],
    'team.updateOverageBudgetCents' => [fn (): mixed => Lakeview::team()->updateOverageBudgetCents(5000), 'PUT /team/overage-budget', ['budget_cents' => 5000]],
    'team.updateOverageBudgetCents to no budget' => [fn (): mixed => Lakeview::team()->updateOverageBudgetCents(null), 'PUT /team/overage-budget', ['budget_cents' => null]],
    'team.addEmbedOrigin' => [fn (): mixed => Lakeview::team()->addEmbedOrigin('https://example.com'), 'POST /team/embed-origins', ['origin' => 'https://example.com']],
    'testAccounts.create' => [fn (): mixed => Lakeview::testAccounts()->create(), 'POST /test-accounts'],
    'videos.renameTag' => [fn (): mixed => Lakeview::videos()->renameTag('tag-1', 'Webinars'), 'PATCH /tags/tag-1', ['name' => 'Webinars']],
    'videos.moveToFolder' => [fn (): mixed => Lakeview::videos()->moveToFolder('vid-1', 7), 'PUT /videos/vid-1/folder', ['folder_id' => 7]],
    'videos.moveToFolder out of every folder' => [fn (): mixed => Lakeview::videos()->moveToFolder('vid-1', null), 'PUT /videos/vid-1/folder', ['folder_id' => null]],
    'videos.previewReprocess' => [fn (): mixed => Lakeview::videos()->previewReprocess('vid-1'), 'POST /videos/vid-1/reprocess as a dry run'],
    'videos.previewRetryFailed' => [fn (): mixed => Lakeview::videos()->previewRetryFailed('vid-1'), 'POST /videos/vid-1/retry-failed as a dry run'],
    'videos.previewTranscribeAnyway' => [fn (): mixed => Lakeview::videos()->previewTranscribeAnyway('vid-1'), 'POST /videos/vid-1/transcribe-anyway as a dry run'],
    'videos.previewRetranscribe' => [fn (): mixed => Lakeview::videos()->previewRetranscribe('vid-1', 'sq'), 'POST /videos/vid-1/retranscribe as a dry run', ['language' => 'sq']],
    'videos.previewRequestCaptionTranslations' => [fn (): mixed => Lakeview::videos()->previewRequestCaptionTranslations('vid-1', ['fr']), 'POST /videos/vid-1/caption-translations as a dry run', ['target_languages' => ['fr'], 'audio_track_id' => null, 'retranslate' => false, 'force' => false]],
    'videos.requestCaptionTranslations' => [fn (): mixed => Lakeview::videos()->requestCaptionTranslations('vid-1', ['fr', 'de'], 'at-1', retranslate: true), 'POST /videos/vid-1/caption-translations', ['target_languages' => ['fr', 'de'], 'audio_track_id' => 'at-1', 'retranslate' => true, 'force' => false]],
    'videos.replaceSource' => [fn (): mixed => Lakeview::videos()->replaceSource('vid-1', 'up-1', [['part_number' => 1, 'etag' => 'e1']]), 'POST /videos/vid-1/replace-source', ['upload_session_id' => 'up-1', 'parts' => [['part_number' => 1, 'etag' => 'e1']]]],
    'videos.replaceSource with source metadata' => [fn (): mixed => Lakeview::videos()->replaceSource('vid-1', 'up-1', [], ['codec' => 'h264']), 'POST /videos/vid-1/replace-source', ['upload_session_id' => 'up-1', 'parts' => [], 'source_metadata' => ['codec' => 'h264']]],
    'videos.replaceChapters with none' => [fn (): mixed => Lakeview::videos()->replaceChapters('vid-1', []), 'PUT /videos/vid-1/chapters', ['chapters' => []]],
    'videos.retranscribe' => [fn (): mixed => Lakeview::videos()->retranscribe('vid-1'), 'POST /videos/vid-1/retranscribe', []],
    'videos.retranscribe in a language' => [fn (): mixed => Lakeview::videos()->retranscribe('vid-1', 'sq'), 'POST /videos/vid-1/retranscribe', ['language' => 'sq']],
    'videos.correctTranscript' => [fn (): mixed => Lakeview::videos()->correctTranscript('vid-1', 3, [['index' => 0, 'text' => 'Hi']]), 'PUT /videos/vid-1/transcript', ['version' => 3, 'segments' => [['index' => 0, 'text' => 'Hi']]]],
    'videos.list' => [fn (): mixed => Lakeview::videos()->list(), 'GET /videos'],
    'videos.list in no folder' => [fn (): mixed => Lakeview::videos()->list(folderId: null), 'GET /videos', null, ['filter[folder_id]' => 'null']],
    'videos.list filtered' => [fn (): mixed => Lakeview::videos()->list(7, ['a', 'b'], ['region' => ['eu', 'us'], 'public' => true], ['owner'], true), 'GET /videos', null, ['filter[folder_id]' => '7', 'filter[tags]' => 'a,b', 'filter[custom_fields.region]' => ['eu', 'us'], 'filter[custom_fields.public]' => 'true', 'filter[custom_fields_missing]' => 'owner', 'filter[not_matching_fields]' => 'true']],
    'videos.page' => [fn (): mixed => Lakeview::videos()->page(2, 7, 'webinar', true, ['live', 'upload'], true), 'GET /videos', null, ['filter[folder_id]' => '7', 'filter[include_subfolders]' => 'true', 'filter[search]' => 'webinar', 'filter[status]' => 'ready', 'filter[origin]' => 'live,upload', 'page' => 2]],
    'webhookEndpoints.rotateSecret' => [fn (): mixed => Lakeview::webhookEndpoints()->rotateSecret('we-1'), 'POST /webhook-endpoints/we-1/secret'],
]);

it('sends what the method says', function (Closure $call, string $operation, ?array $body = null, array $query = []): void {
    $mock = OpenApiSpec::fake();

    $call();

    $sent = $mock->getLastPendingRequest();
    $path = preg_replace('#^.*?/api/v1#', '', (string) parse_url((string) $sent?->getUrl(), PHP_URL_PATH));
    $dryRun = $sent?->headers()->get('Prefer') === 'dry-run' ? ' as a dry run' : '';

    expect($sent?->getMethod()->value.' '.$path.$dryRun)->toBe($operation)
        ->and($sent?->body()?->all())->toBe($body)
        ->and(array_diff_key($sent?->query()->all() ?? [], ['page' => 1]))->toBe(array_diff_key($query, ['page' => 1]))
        ->and($sent?->query()->get('page'))->toBe($query['page'] ?? ($sent?->query()->get('page') === null ? null : 1));
})->with('hand-written methods');

it('sends the token as a Bearer header, and no Authorization header without one', function (): void {
    $mock = OpenApiSpec::fake();

    fakeConnector()->send(new GetCapabilitiesRequest);
    expect($mock->getLastPendingRequest()?->headers()->get('Authorization'))->toBe('Bearer tok')
        ->and($mock->getLastPendingRequest()?->headers()->get('Accept'))->toBe('application/vnd.api+json');

    new LakeviewConnector('https://example.test/api/v1')->send(new GetCapabilitiesRequest);
    expect($mock->getLastPendingRequest()?->headers()->get('Authorization'))->toBeNull();
});

it('sends a caption file and its language as multipart parts', function (): void {
    $mock = OpenApiSpec::fake();

    Lakeview::assets()->attach('vid-1', 'en', "WEBVTT\n\nHi", 'captions.vtt');
    $parts = $mock->getLastPendingRequest()?->body()?->all();
    expect([$parts[0]->name, $parts[0]->value])->toBe(['language', 'en'])
        ->and([$parts[1]->name, $parts[1]->value, $parts[1]->filename])->toBe(['file', "WEBVTT\n\nHi", 'captions.vtt']);

    Lakeview::assets()->update('ast-1', "WEBVTT\n\nHello", 'fixed.vtt');
    $parts = $mock->getLastPendingRequest()?->body()?->all();
    expect($mock->getLastPendingRequest()?->getMethod())->toBe(Method::PUT)
        ->and([$parts[0]->name, $parts[0]->value, $parts[0]->filename])->toBe(['file', "WEBVTT\n\nHello", 'fixed.vtt']);
});

it('sends the Idempotency-Key the caller sets on a registration', function (): void {
    $mock = OpenApiSpec::fake();

    Lakeview::liveEvents()->createRegistration('le-1', 'Ada', 'Lovelace', 'ada@example.com', idempotencyKey: 'key-1');

    expect($mock->getLastPendingRequest()?->headers()->get('Idempotency-Key'))->toBe('key-1');
});

it('uploads an audio track in parts and finalizes it with their ETags', function (): void {
    fakeStorage();
    $file = tempUploadFile('0123456789', '.mp3');
    $mock = Saloon::fake([
        CreateAudioTrackUploadRequest::class => MockResponse::make(uploadPlanEnvelope([1, 2, 3]), 201),
        FinalizeAudioTrackUploadRequest::class => MockResponse::make(OpenApiSpec::answer('v1.videos.audio-track-uploads.finalize')[1], 201),
    ]);

    $track = Lakeview::audioTracks()->upload('vid-1', $file, 142);

    expect($track)->toBeInstanceOf(AudioTrackData::class)
        ->and(array_column(storageCalls(), 'content'))->toBe(['0123', '4567', '89'])
        ->and($mock->getLastPendingRequest()?->getUrl())->toEndWith('/videos/vid-1/audio-track-uploads/u-1/finalize')
        ->and($mock->getLastPendingRequest()?->body()?->all())->toBe([
            'declared_duration_seconds' => 142,
            'parts' => [
                ['part_number' => 1, 'etag' => 'put-etag-1'],
                ['part_number' => 2, 'etag' => 'put-etag-2'],
                ['part_number' => 3, 'etag' => 'put-etag-3'],
            ],
        ]);
});

it('reads one page of Videos with the totals of the whole list', function (): void {
    $body = OpenApiSpec::answer('v1.videos.index')[1];
    $body['meta'] = ['last_page' => 3, 'total' => 61, 'ready_total' => 40] + $body['meta'];
    Saloon::fake([ListVideosRequest::class => MockResponse::make($body, 200)]);

    $page = Lakeview::videos()->page(page: 2);

    expect($page->videos)->toHaveCount(1)
        ->and([$page->page, $page->lastPage, $page->total, $page->readyTotal])->toBe([2, 3, 61, 40]);
    Saloon::assertSentCount(1);
});

it('reads what an answer carries beside the attributes of its model', function (): void {
    $answer = function (string $operationId, array $changes): array {
        $body = OpenApiSpec::answer($operationId)[1];
        foreach ($changes as $key => $value) {
            data_set($body, $key, $value);
        }
        Saloon::fake(['*' => MockResponse::make($body, OpenApiSpec::answer($operationId)[0])]);

        return $body;
    };

    $answer('v1.capabilities.index', ['meta.test_account' => ['expires_at' => '2026-12-20T00:00:00Z', 'claim_url' => null]]);
    $testAccount = Lakeview::capabilities()->list()->meta->testAccount;
    expect([$testAccount?->expiresAt, $testAccount?->claimUrl])->toBe(['2026-12-20T00:00:00Z', null]);

    $answer('v1.live-events.store', ['meta.ingest' => ['server_url' => 'rtmps://ingest.example.test/live', 'stream_key' => 'sk-1']]);
    $liveEvent = Lakeview::liveEvents()->create(['title' => 'Launch']);
    expect([$liveEvent->ingestServerUrl, $liveEvent->ingestStreamKey])->toBe(['rtmps://ingest.example.test/live', 'sk-1']);

    $rendition = OpenApiSpec::answer('v1.videos.renditions.index')[1]['data'][0];
    $answer('v1.videos.show', [
        'data.relationships.renditions.data' => [['type' => 'renditions', 'id' => $rendition['id']], ['type' => 'renditions', 'id' => 'not-included']],
        'data.meta.available_actions' => ['archive'],
        'included' => [$rendition, ['type' => 'folders', 'id' => $rendition['id']]],
    ]);
    $video = Lakeview::videos()->get('vid-1');
    expect($video->renditions)->toHaveCount(1)
        ->and($video->renditions[0]->id)->toBe($rendition['id'])
        ->and($video->availableActions)->toBe(['archive']);

    $subfolder = OpenApiSpec::answer('v1.folders.show')[1]['data'];
    $subfolder['id'] = 'fol-2';
    $inFolder = OpenApiSpec::answer('v1.videos.show')[1]['data'];
    $answer('v1.folders.show', [
        'data.relationships' => ['subfolders' => ['data' => [['type' => 'folders', 'id' => 'fol-2']]], 'videos' => ['data' => [['type' => 'videos', 'id' => $inFolder['id']]]]],
        'included' => [$subfolder, $inFolder],
    ]);
    $folder = Lakeview::folders()->get('fol-1');
    expect(array_column($folder->subfolders, 'id'))->toBe(['fol-2'])
        ->and(array_column($folder->videos, 'id'))->toBe([$inFolder['id']]);

    $answer('v1.screenings.playback.show', ['data.attributes.screening_id' => 'scr-1']);
    $playback = Lakeview::screenings()->playback('scr-1');
    expect($playback->passRequest('user-42'))->toBe(['screening' => 'scr-1', 'viewer_ref' => 'user-42'])
        ->and($playback->passRequest())->toBe(['screening' => 'scr-1']);
});
