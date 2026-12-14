<?php

declare(strict_types=1);

use Lakeview\Sdk\Data\LiveStreamData;
use Lakeview\Sdk\Data\RenditionData;
use Lakeview\Sdk\Data\StorageStatsData;
use Lakeview\Sdk\Data\TagData;
use Lakeview\Sdk\Data\UsageStatsData;
use Lakeview\Sdk\Data\VideoData;
use Lakeview\Sdk\Data\WebhookEndpointData;
use Lakeview\Sdk\Exceptions\ResourceNotFoundException;
use Lakeview\Sdk\Facades\Lakeview;
use Lakeview\Sdk\Requests\Tags\ListTagsRequest;
use Lakeview\Sdk\Requests\Videos\GetVideoRequest;
use Lakeview\Sdk\Requests\Videos\ListVideoRenditionsRequest;
use Lakeview\Sdk\Requests\Videos\ListVideosRequest;
use Saloon\Http\Faking\MockResponse;
use Saloon\Laravel\Facades\Saloon;

it('flattens the JSON:API envelope, exposing meta.available_actions and relationship IDs as flat DTO fields', function (): void {
    Saloon::fake([
        GetVideoRequest::class => MockResponse::make(videoEnvelope(), 200),
    ]);

    $connector = fakeConnector();
    $video = $connector->send(new GetVideoRequest('vid-1'))->dto();

    expect($video)->toBeInstanceOf(VideoData::class)
        ->and($video->id)->toBe('vid-1')
        ->and($video->title)->toBe('Product demo')
        ->and($video->description)->toBe('A short walkthrough')
        ->and($video->status)->toBe('ready')
        ->and($video->duration)->toBe(142)
        ->and($video->resolutionWidth)->toBe(1920)
        ->and($video->resolutionHeight)->toBe(1080)
        ->and($video->fileSize)->toBe(8_388_608)
        ->and($video->mimeType)->toBe('video/mp4')
        ->and($video->processingStatus)->toBe('completed')
        ->and($video->orientation)->toBe('landscape')
        ->and($video->createdAt)->toBe('2025-01-15T10:00:00Z')
        ->and($video->updatedAt)->toBe('2025-01-15T10:05:00Z')
        ->and($video->availableActions)->toBe(['reprocess_video', 'archive_video'])
        ->and($video->renditionIds)->toBe(['rnd-1', 'rnd-2'])
        ->and($video->assetIds)->toBe(['ast-1'])
        ->and($video->latestProcessingJobId)->toBe('job-99')
        ->and($video->folderId)->toBeNull()
        ->and($video->tags)->toBe(['onboarding', 'product-demo']);
});

it('says where a video came from and names the live stream it is the recording of', function (array $attributes, string $origin, ?string $liveStreamId): void {
    Saloon::fake([
        GetVideoRequest::class => MockResponse::make(videoEnvelope($attributes), 200),
        ListVideosRequest::class => MockResponse::make(videoListPage([videoEnvelope($attributes)['data']]), 200),
    ]);

    $video = Lakeview::videos()->get('vid-1');
    $listed = Lakeview::videos()->list()[0];

    expect($video->origin)->toBe($origin)
        ->and($video->liveStreamId)->toBe($liveStreamId)
        ->and($listed->origin)->toBe($origin)
        ->and($listed->liveStreamId)->toBe($liveStreamId);
})->with([
    'an uploaded video' => [[], 'uploaded', null],
    'an imported video' => [['origin' => 'imported'], 'imported', null],
    'the recording of a live stream' => [['origin' => 'live', 'live_stream_id' => '01jq8z5k3v9x2m4n6p8r0t1w3y'], 'live', '01jq8z5k3v9x2m4n6p8r0t1w3y'],
]);

it('has no tags when the server sends none', function (): void {
    Saloon::fake([
        GetVideoRequest::class => MockResponse::make(videoEnvelope(['tags' => []]), 200),
    ]);

    expect(Lakeview::videos()->get('vid-1')->tags)->toBe([]);
});

it('Lakeview::videos()->tags() lists the tags in the order the server sends', function (): void {
    Saloon::fake([
        ListTagsRequest::class => MockResponse::make(tagsEnvelope(), 200),
    ]);

    $tags = Lakeview::videos()->tags();

    expect($tags)->toHaveCount(2)
        ->and($tags[0])->toBeInstanceOf(TagData::class)
        ->and($tags[0]->toArray())->toBe(['id' => 'onboarding', 'teamId' => 42, 'createdBy' => ['type' => 'api_key', 'id' => 7], 'name' => 'onboarding'])
        ->and($tags[1]->name)->toBe('product-demo')
        ->and($tags[1]->createdBy)->toBeNull();

    Saloon::assertSent(fn (ListTagsRequest $request): bool => $request->resolveEndpoint() === '/tags');
});

it('sets renditions to an empty array when included is absent', function (): void {
    Saloon::fake([
        GetVideoRequest::class => MockResponse::make(videoEnvelope(), 200),
    ]);

    $connector = fakeConnector();
    $video = $connector->send(new GetVideoRequest('vid-1'))->dto();

    expect($video->renditions)->toBe([]);
});

// The server omits 'relationships' entirely on a GET without ?include=.
it('has empty relationship fields when the server omits relationships (default response shape)', function (): void {
    $data = videoEnvelope()['data'];
    unset($data['relationships']);
    Saloon::fake([
        GetVideoRequest::class => MockResponse::make(['data' => $data], 200),
    ]);

    $connector = fakeConnector();
    $video = $connector->send(new GetVideoRequest('vid-1'))->dto();

    expect($video->renditionIds)->toBe([])
        ->and($video->assetIds)->toBe([])
        ->and($video->latestProcessingJobId)->toBeNull()
        ->and($video->renditions)->toBe([]);
});

it('hydrates included renditions into typed RenditionData DTOs', function (): void {
    $envelope = videoEnvelope();
    $envelope['included'] = [
        renditionResource('rnd-1', 'video', '1080p', 5_000_000),
        renditionResource('rnd-2', 'video', '720p', 2_500_000),
    ];

    Saloon::fake([
        GetVideoRequest::class => MockResponse::make($envelope, 200),
    ]);

    $connector = fakeConnector();
    $video = $connector->send(new GetVideoRequest('vid-1'))->dto();

    expect($video->renditions)->toHaveCount(2);

    $first = $video->renditions[0];
    expect($first)->toBeInstanceOf(RenditionData::class)
        ->and($first->id)->toBe('rnd-1')
        ->and($first->kind)->toBe('video')
        ->and($first->resolutionLabel)->toBe('1080p')
        ->and($first->bitrate)->toBe(5_000_000)
        ->and($first->status)->toBe('ready');

    $second = $video->renditions[1];
    expect($second)->toBeInstanceOf(RenditionData::class)
        ->and($second->id)->toBe('rnd-2')
        ->and($second->resolutionLabel)->toBe('720p');
});

it('only hydrates included resources that are referenced in the relationships', function (): void {
    $envelope = videoEnvelope();
    $envelope['included'] = [
        renditionResource('rnd-1', 'video', '1080p', 5_000_000),
        renditionResource('rnd-99', 'video', '480p', 1_000_000), // not in relationships
    ];

    Saloon::fake([
        GetVideoRequest::class => MockResponse::make($envelope, 200),
    ]);

    $connector = fakeConnector();
    $video = $connector->send(new GetVideoRequest('vid-1'))->dto();

    // Only rnd-1 is in relationships.renditions.
    expect($video->renditions)->toHaveCount(1)
        ->and($video->renditions[0]->id)->toBe('rnd-1');
});

dataset('envelopeLeakDtos', [
    'VideoData' => [fn (): VideoData => VideoData::fromJsonApi(videoEnvelope()['data'])],
    'LiveStreamData' => [fn (): LiveStreamData => LiveStreamData::fromJsonApi(liveStreamResource())],
    'WebhookEndpointData' => [fn (): WebhookEndpointData => WebhookEndpointData::fromJsonApi(webhookEndpointResource())],
    'StorageStatsData' => [fn (): StorageStatsData => StorageStatsData::fromJsonApi(storageEnvelope()['data'])],
    'UsageStatsData' => [fn (): UsageStatsData => UsageStatsData::fromJsonApi(usageEnvelope()['data'])],
]);

it('does not expose raw JSON:API envelope fields through toArray() on any resource DTO', function (Closure $hydrate): void {
    // Callers serialize through toArray(), so the JSON:API wrapper keys must not appear there.
    $keys = array_keys($hydrate()->toArray());

    expect($keys)->not->toContain('data')
        ->and($keys)->not->toContain('type')
        ->and($keys)->not->toContain('attributes')
        ->and($keys)->not->toContain('relationships')
        ->and($keys)->not->toContain('links');
})->with('envelopeLeakDtos');

it('flattens a renditions list response into a list of flat DTOs', function (): void {
    Saloon::fake([
        ListVideoRenditionsRequest::class => MockResponse::make([
            'data' => [
                renditionResource('rnd-1', 'video', '1080p', 5_000_000),
                renditionResource('rnd-2', 'video', '720p', 2_500_000),
            ],
        ], 200),
    ]);

    $connector = fakeConnector();
    $list = $connector->send(new ListVideoRenditionsRequest('vid-1'))->dto();

    expect(array_map(fn (RenditionData $rendition): string => $rendition->id, $list))->toBe(['rnd-1', 'rnd-2']);

    $item = $list[0];
    expect($item->id)->toBe('rnd-1')
        ->and($item->kind)->toBe('video')
        ->and($item->resolutionLabel)->toBe('1080p')
        ->and($item->bitrate)->toBe(5_000_000)
        ->and($item->status)->toBe('ready');
});

it('returns an empty list when the video has no renditions', function (): void {
    Saloon::fake([
        ListVideoRenditionsRequest::class => MockResponse::make([
            'data' => [],
        ], 200),
    ]);

    $connector = fakeConnector();
    $list = $connector->send(new ListVideoRenditionsRequest('vid-1'))->dto();

    expect($list)->toBe([]);
});

it('resource methods throw the typed exception', function (): void {
    Saloon::fake([
        GetVideoRequest::class => MockResponse::make(
            ['errors' => [['status' => '404', 'code' => 'resource_not_found', 'detail' => 'Not Found']]],
            404
        ),
    ]);

    expect(fn () => Lakeview::videos()->get('missing-id'))->toThrow(
        function (ResourceNotFoundException $exception): void {
            expect($exception->getStatus())->toBe(404)
                ->and($exception->errorCode)->toBe('resource_not_found');
        },
    );
});

it('Lakeview::videos() returns a VideosResource that sends GetVideoRequest', function (): void {
    Saloon::fake([
        GetVideoRequest::class => MockResponse::make(videoEnvelope(), 200),
    ]);

    $video = Lakeview::videos()->get('vid-1');

    expect($video->id)->toBe('vid-1')
        ->and($video->title)->toBe('Product demo');

    Saloon::assertSent(fn (GetVideoRequest $request): bool => $request->resolveEndpoint() === '/videos/vid-1');
});

it('Lakeview::videos()->renditions() sends ListVideoRenditionsRequest and returns a list of RenditionData', function (): void {
    Saloon::fake([
        ListVideoRenditionsRequest::class => MockResponse::make([
            'data' => [
                renditionResource('rnd-1', 'video', '1080p', 5_000_000),
                renditionResource('rnd-2', 'video', '720p', 2_500_000),
            ],
        ], 200),
    ]);

    $list = Lakeview::videos()->renditions('vid-1');

    expect(array_map(fn (RenditionData $rendition): string => $rendition->id, $list))->toBe(['rnd-1', 'rnd-2']);

    Saloon::assertSent(fn (ListVideoRenditionsRequest $request): bool => $request->resolveEndpoint() === '/videos/vid-1/renditions');
});
