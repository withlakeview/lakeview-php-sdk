<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Lakeview\Sdk\Exceptions\MissingFieldException;
use Lakeview\Sdk\Exceptions\ResourceNotFoundException;
use Lakeview\Sdk\Facades\Lakeview;
use Lakeview\Sdk\Requests\Folders\ListFoldersRequest;
use Lakeview\Sdk\Requests\GetCapabilitiesRequest;
use Lakeview\Sdk\Requests\Imports\CreateImportRequest;
use Lakeview\Sdk\Requests\Team\GetTeamStorageRequest;
use Lakeview\Sdk\Requests\Videos\GetVideoRequest;
use Lakeview\Sdk\Tests\Support\OpenApiSpec;
use Saloon\Http\Faking\MockResponse;
use Saloon\Laravel\Facades\Saloon;

const CALLER_TRACE_ID = '01JFTRACE00000000000000001';

it('sends the Trace Id from Context unchanged', function (string $requestClass, array $body, Closure $call): void {
    $mock = Saloon::fake([$requestClass => MockResponse::make($body, 200)]);

    Context::add('trace_id', CALLER_TRACE_ID);

    $call();

    expect($mock->getLastPendingRequest()->headers()->get('X-Trace-Id'))->toBe(CALLER_TRACE_ID);
})->with([
    'capabilities' => [GetCapabilitiesRequest::class, OpenApiSpec::answer('v1.capabilities.index')[1], fn (): mixed => Lakeview::capabilities()->list()],
    'team storage' => [GetTeamStorageRequest::class, OpenApiSpec::answer('v1.team.storage')[1], fn (): mixed => Lakeview::team()->storage()],
    'video' => [GetVideoRequest::class, OpenApiSpec::answer('v1.videos.show')[1], fn (): mixed => Lakeview::videos()->get('vid-1')],
    'folder list' => [ListFoldersRequest::class, OpenApiSpec::answer('v1.folders.index')[1], fn (): mixed => Lakeview::folders()->list()],
    'import create' => [CreateImportRequest::class, OpenApiSpec::answer('v1.imports.store')[1], fn (): mixed => Lakeview::imports()->createFromUrl('https://cdn.example.com/master.mp4')],
]);

it('sends a fresh ULID when the Context Trace Id is not a ULID, and leaves Context as the app set it', function (string $appTraceId): void {
    $mock = Saloon::fake([
        MockResponse::make(['errors' => []], 503),
        MockResponse::make(OpenApiSpec::answer('v1.capabilities.index')[1], 200),
    ]);
    Context::add('trace_id', $appTraceId);

    fakeConnector(tries: 2, retryInterval: 0)->send(new GetCapabilitiesRequest);

    $recorded = $mock->getRecordedResponses();
    $firstId = $recorded[0]->getPendingRequest()->headers()->get('X-Trace-Id');

    // Lakeview would replace such an id with its own, so the app could not find the call by it.
    expect(Str::isUlid($firstId))->toBeTrue()
        ->and($firstId)->not->toBe(trim($appTraceId))
        ->and($recorded[1]->getPendingRequest()->headers()->get('X-Trace-Id'))->toBe($firstId)
        ->and(Context::get('trace_id'))->toBe($appTraceId);
})->with([
    'an id in the app\'s own format' => ['checkout-7f3a'],
    'a ULID with spaces around it' => [' '.CALLER_TRACE_ID.' '],
]);

it('mints a ULID Trace Id when Context has no usable one, and stores it in Context', function (Closure $arrangeContext): void {
    $mock = Saloon::fake([GetCapabilitiesRequest::class => MockResponse::make(OpenApiSpec::answer('v1.capabilities.index')[1], 200)]);

    $arrangeContext();

    Lakeview::capabilities()->list();

    $sent = $mock->getLastPendingRequest()->headers()->get('X-Trace-Id');

    expect(Str::isUlid($sent))->toBeTrue()
        ->and(Context::get('trace_id'))->toBe($sent);
})->with([
    'key missing' => [fn (): null => null],
    'key holds null' => [fn (): mixed => Context::add('trace_id')],
    'key holds an empty string' => [fn (): mixed => Context::add('trace_id', '')],
    'key holds a non-string' => [fn (): mixed => Context::add('trace_id', 12345)],
    'key holds a single space' => [fn (): mixed => Context::add('trace_id', ' ')],
    'key holds only tabs and line breaks' => [fn (): mixed => Context::add('trace_id', "\t\r\n")],
]);

it('reads the Trace Id when each request goes out, not when the connector is built', function (): void {
    $mock = Saloon::fake([GetCapabilitiesRequest::class => MockResponse::make(OpenApiSpec::answer('v1.capabilities.index')[1], 200)]);
    $connector = fakeConnector();

    Context::add('trace_id', '01JFTRACE00000000000000002');
    $connector->send(new GetCapabilitiesRequest);

    Context::add('trace_id', CALLER_TRACE_ID);
    $connector->send(new GetCapabilitiesRequest);

    expect($mock->getLastPendingRequest()->headers()->get('X-Trace-Id'))->toBe(CALLER_TRACE_ID);
});

it('resends the same Trace Id when a request is retried', function (): void {
    $mock = Saloon::fake([
        MockResponse::make(['errors' => []], 503),
        MockResponse::make(OpenApiSpec::answer('v1.capabilities.index')[1], 200),
    ]);

    // Context starts empty, so the retry must reuse the id the first attempt minted.
    fakeConnector(tries: 2, retryInterval: 0)->send(new GetCapabilitiesRequest);

    $recorded = $mock->getRecordedResponses();

    expect($recorded)->toHaveCount(2);

    $firstId = $recorded[0]->getPendingRequest()->headers()->get('X-Trace-Id');
    $secondId = $recorded[1]->getPendingRequest()->headers()->get('X-Trace-Id');

    expect(Str::isUlid($firstId))->toBeTrue()
        ->and($secondId)->toBe($firstId);
});

it('sends the Context Trace Id even when the request sets its own X-Trace-Id header', function (): void {
    $mock = Saloon::fake([GetCapabilitiesRequest::class => MockResponse::make(OpenApiSpec::answer('v1.capabilities.index')[1], 200)]);
    Context::add('trace_id', CALLER_TRACE_ID);

    $request = new GetCapabilitiesRequest;
    $request->headers()->add('X-Trace-Id', 'hand-set-trace');
    fakeConnector()->send($request);

    expect($mock->getLastPendingRequest()->headers()->get('X-Trace-Id'))->toBe(CALLER_TRACE_ID);
});

it('gives an API error the Trace Id Lakeview answered with, and names it in the message', function (array $responseHeaders, string $expected): void {
    Saloon::fake([GetVideoRequest::class => MockResponse::make(['errors' => [['code' => 'resource_not_found']]], 404, $responseHeaders)]);
    Context::add('trace_id', CALLER_TRACE_ID);

    try {
        Lakeview::videos()->get('vid-1');
        $this->fail('Expected ResourceNotFoundException.');
    } catch (ResourceNotFoundException $exception) {
        expect($exception->traceId)->toBe($expected)
            ->and($exception->getMessage())->toEndWith("(trace id {$expected})");
    }
})->with([
    'the answer carries one' => [['X-Trace-Id' => '01JFTRACE00000000000000009'], '01JFTRACE00000000000000009'],
    'the answer carries none, so the id that was sent' => [[], CALLER_TRACE_ID],
]);

it('names the Trace Id in the message of an error the SDK raises on an answer', function (): void {
    Saloon::fake([GetVideoRequest::class => MockResponse::make(['data' => ['id' => 'vid-1', 'type' => 'videos', 'attributes' => []]], 200)]);
    Context::add('trace_id', CALLER_TRACE_ID);

    try {
        Lakeview::videos()->get('vid-1');
        $this->fail('Expected MissingFieldException.');
    } catch (MissingFieldException $exception) {
        expect($exception->traceId)->toBe(CALLER_TRACE_ID)
            ->and($exception->getMessage())->toEndWith('(trace id '.CALLER_TRACE_ID.')');
    }
});
