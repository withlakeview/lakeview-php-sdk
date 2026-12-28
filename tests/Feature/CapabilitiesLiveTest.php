<?php

declare(strict_types=1);

use Lakeview\Sdk\LakeviewConnector;
use Lakeview\Sdk\Requests\Capabilities\ListRequest;
use Saloon\Http\Faking\MockClient;

/**
 * The pre-push gate has no live API, so this skips unless both env vars are set:
 *   LAKEVIEW_SDK_BASE_URL  e.g. https://lakeview.test/api/v1
 *   LAKEVIEW_SDK_TOKEN     a real API Token
 */
it('reads capabilities end to end against a live API and token', function (): void {
    $baseUrl = (string) getenv('LAKEVIEW_SDK_BASE_URL');
    $token = (string) getenv('LAKEVIEW_SDK_TOKEN');

    if ($baseUrl === '' || $token === '') {
        $this->markTestSkipped('Set LAKEVIEW_SDK_BASE_URL and LAKEVIEW_SDK_TOKEN to run the live e2e proof.');
    }

    MockClient::destroyGlobal();
    $connector = new LakeviewConnector($baseUrl, $token);

    $response = $connector->send(new ListRequest);

    expect($response->status())->toBe(200)
        ->and($response->json('data'))->toBeArray();
})->group('live');
