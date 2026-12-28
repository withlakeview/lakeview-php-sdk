<?php

declare(strict_types=1);

use Lakeview\Sdk\LakeviewConnector;
use Saloon\Enums\Method;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\Request;

test('a call to Lakeview gives up on a connect after 3 seconds and on an answer after 8', function (): void {
    fakeLakeview(['*' => MockResponse::make()]);
    $request = new class extends Request
    {
        protected Method $method = Method::GET;

        public function resolveEndpoint(): string
        {
            return '/me';
        }
    };

    $config = (new LakeviewConnector('https://example.test/api/v1', 'tok'))->createPendingRequest($request)->config()->all();

    expect($config)->toMatchArray(['connect_timeout' => 3, 'timeout' => 8]);
});
