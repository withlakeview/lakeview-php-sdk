<?php

declare(strict_types=1);

use Lakeview\Sdk\Requests\Capabilities\ListRequest;
use Lakeview\Sdk\Tests\Support\OpenApiSpec;

it('names the SDK and its installed version in the User-Agent, so Lakeview can tell which versions call it', function (): void {
    OpenApiSpec::fake();
    $headers = fakeConnector()->createPendingRequest(new ListRequest)->headers();

    // The number depends on how Composer installed this checkout (a branch such as `dev-main`,
    // or `1.0.0+no-version-set` on a fresh resolve), so only its presence is checked.
    expect($headers->get('User-Agent'))->toMatch('~^lakeview-php-sdk/\S+$~')
        ->and($headers->get('User-Agent'))->not->toBe('lakeview-php-sdk/unknown');
});
