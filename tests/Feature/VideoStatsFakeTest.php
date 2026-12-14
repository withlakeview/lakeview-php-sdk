<?php

declare(strict_types=1);

use Lakeview\Sdk\Data\ViewerRowData;
use Lakeview\Sdk\Facades\Lakeview;
use Lakeview\Sdk\Requests\Videos\GetVideoTotalsRequest;
use Lakeview\Sdk\Requests\Videos\ListVideoViewersRequest;
use Saloon\Enums\Method;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\Response;
use Saloon\Laravel\Facades\Saloon;

it("reads a Video's Viewer Rows across cursor pages with the same filter", function (): void {
    Saloon::fake([
        MockResponse::make(viewerRowPage([viewerRow()], 'page-2')),
        MockResponse::make(viewerRowPage([viewerRow('row-2', 'member-2', 0, 42, null)], null)),
    ]);

    $rows = Lakeview::stats()->viewers('vid-1', changedSince: '2026-11-20T00:00:00Z');

    expect(array_map(fn (ViewerRowData $row): array => $row->toArray(), $rows))->toBe([
        ['id' => 'row-1', 'viewerRef' => 'member-1', 'liveSecondsWatched' => 60, 'onDemandSecondsWatched' => 12, 'changedAt' => '2026-11-21T02:00:00Z'],
        ['id' => 'row-2', 'viewerRef' => 'member-2', 'liveSecondsWatched' => 0, 'onDemandSecondsWatched' => 42, 'changedAt' => null],
    ]);

    $filters = ['filter[changed_since]' => '2026-11-20T00:00:00Z'];

    foreach ([$filters, [...$filters, 'cursor' => 'page-2']] as $query) {
        Saloon::assertSent(function (ListVideoViewersRequest $request, Response $response) use ($query): bool {
            $sent = $response->getPendingRequest();

            return $sent->getMethod() === Method::GET
                && $sent->getUrl() === 'https://withlakeview.com/api/v1/videos/vid-1/viewers'
                && $sent->query()->all() === $query;
        });
    }
});

it('filters Viewer Rows by Viewer Ref when given', function (?string $viewerRef, array $query): void {
    Saloon::fake([ListVideoViewersRequest::class => MockResponse::make(viewerRowPage([], null))]);

    expect(Lakeview::stats()->viewers('vid-1', viewerRef: $viewerRef))->toBe([]);

    Saloon::assertSent(fn (ListVideoViewersRequest $request, Response $response): bool => $response->getPendingRequest()->query()->all() === $query);
})->with([
    'one viewer' => ['member-1', ['filter[viewer_ref]' => 'member-1']],
    'all viewers' => [null, []],
]);

it('reads the live, on-demand and whole Video Totals from the response', function (): void {
    Saloon::fake([GetVideoTotalsRequest::class => MockResponse::make(videoTotalsEnvelope())]);

    $totals = Lakeview::stats()->totals('vid-1');

    expect($totals->live->completionRate)->toBeNull()
        ->and($totals->onDemand->completionRate)->toBe(0.25)
        ->and($totals->toArray())->toBe([
            'id' => 'vid-1',
            'whole' => ['viewers' => 9, 'plays' => 14, 'minutesWatched' => 52.5, 'completionRate' => 0.25, 'averagePercentWatched' => 0.5],
            'live' => ['viewers' => 4, 'plays' => 5, 'minutesWatched' => 20.0, 'completionRate' => null, 'averagePercentWatched' => null],
            'onDemand' => ['viewers' => 7, 'plays' => 9, 'minutesWatched' => 32.5, 'completionRate' => 0.25, 'averagePercentWatched' => 0.5],
        ]);

    Saloon::assertSent(function (GetVideoTotalsRequest $request, Response $response): bool {
        $sent = $response->getPendingRequest();

        return $sent->getMethod() === Method::GET
            && $sent->getUrl() === 'https://withlakeview.com/api/v1/videos/vid-1/totals'
            && $sent->query()->all() === [];
    });
});
