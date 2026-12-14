<?php

declare(strict_types=1);

use Lakeview\Sdk\Data\CapabilityData;
use Lakeview\Sdk\Facades\Lakeview;
use Lakeview\Sdk\LakeviewConnector;
use Lakeview\Sdk\Requests\GetCapabilitiesRequest;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\Response;
use Saloon\Laravel\Facades\Saloon;

it('Lakeview::capabilities()->list() reads each capability into a typed result', function (): void {
    $body = capabilitiesEnvelope();
    $body['data'][1] = $body['data'][0];
    $body['data'][1]['id'] = 'reprocess_video';
    $body['data'][1]['attributes'] = [
        'ability' => 'videos:write',
        'feature' => null,
        'cost_model' => ['meters' => [['meter' => 'processing_seconds', 'unit' => 'seconds']]],
        'operation' => ['method' => 'post', 'path' => '/v1/videos/{video}/reprocess'],
    ];
    expect($body)->toMatchResponseSchema('get', '/v1/capabilities', 200);
    Saloon::fake([GetCapabilitiesRequest::class => MockResponse::make($body, 200)]);

    $answer = Lakeview::capabilities()->list();
    $capabilities = $answer->data;

    expect(array_map(fn (CapabilityData $capability): string => $capability->id, $capabilities))->toBe(['show_video', 'reprocess_video'])
        ->and($capabilities[1]->toArray())->toBe([
            'id' => 'reprocess_video',
            'ability' => 'videos:write',
            'feature' => null,
            'costModelMeters' => ['processing_seconds' => 'seconds'],
            'operationMethod' => 'post',
            'operationPath' => '/v1/videos/{video}/reprocess',
        ])
        ->and($answer->meta->toArray())->toBe(['plan' => ['webinars' => true, 'studio' => true], 'testAccount' => null]);

    Saloon::assertSent(GetCapabilitiesRequest::class);
});

it('sends the Bearer token and JSON:API accept header', function (): void {
    Saloon::fake([
        GetCapabilitiesRequest::class => MockResponse::make(['data' => []], 200),
    ]);

    $connector = new LakeviewConnector('https://example.test/api/v1', 'secret-token');

    $connector->send(new GetCapabilitiesRequest);

    Saloon::assertSent(function (GetCapabilitiesRequest $request, Response $response): bool {
        $headers = $response->getPendingRequest()->headers();

        return $headers->get('Authorization') === 'Bearer secret-token'
            && $headers->get('Accept') === 'application/vnd.api+json';
    });
});

it('sends no Authorization header when built without a token', function (): void {
    Saloon::fake([
        GetCapabilitiesRequest::class => MockResponse::make(['data' => []], 200),
    ]);

    $connector = new LakeviewConnector('https://example.test/api/v1');

    $connector->send(new GetCapabilitiesRequest);

    Saloon::assertSent(function (GetCapabilitiesRequest $request, Response $response): bool {
        $headers = $response->getPendingRequest()->headers();

        return $headers->get('Authorization') === null
            && $headers->get('Accept') === 'application/vnd.api+json';
    });
});

it('Lakeview::capabilities()->list() reads an action that needs the screenings feature', function (): void {
    $body = capabilitiesEnvelope();
    $body['data'][0]['id'] = 'create_screening';
    $body['data'][0]['attributes'] = [
        'ability' => 'videos:write',
        'feature' => 'screenings',
        'cost_model' => ['meters' => []],
        'operation' => ['method' => 'post', 'path' => '/v1/screenings'],
    ];
    expect($body)->toMatchResponseSchema('get', '/v1/capabilities', 200);
    Saloon::fake([GetCapabilitiesRequest::class => MockResponse::make($body, 200)]);

    expect(Lakeview::capabilities()->list()->data[0]->feature)->toBe('screenings');
});

it('Lakeview::capabilities()->list() reads when a test account is deleted and the link that keeps it', function (): void {
    $body = capabilitiesEnvelope();
    $body['meta']['test_account'] = ['expires_at' => '2026-12-20T00:00:00Z', 'claim_url' => null];
    expect($body)->toMatchResponseSchema('get', '/v1/capabilities', 200);
    Saloon::fake([GetCapabilitiesRequest::class => MockResponse::make($body, 200)]);

    $testAccount = Lakeview::capabilities()->list()->meta->testAccount;

    expect($testAccount?->expiresAt)->toBe('2026-12-20T00:00:00Z')
        ->and($testAccount?->claimUrl)->toBeNull();
});
