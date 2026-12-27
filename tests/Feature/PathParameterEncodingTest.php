<?php

declare(strict_types=1);

use Lakeview\Sdk\Requests\Assets\AttachRequest;
use Lakeview\Sdk\Requests\LiveStreams\EndRequest;

/**
 * A caller may pass untrusted input as an id. Left unencoded, '/', '..', '?' or '#'
 * could point the request at a different endpoint or add a query string, sent with the
 * caller's API Token. So every request encodes its path ids.
 */
const PATH_INJECTION_PAYLOAD = '../team/tokens';

it('percent-encodes a malicious id when the parameter sits in the middle of the path', function (): void {
    $endpoint = (new AttachRequest(PATH_INJECTION_PAYLOAD, []))->resolveEndpoint();

    expect($endpoint)->toBe('/videos/..%2Fteam%2Ftokens/assets')
        ->and($endpoint)->not->toContain('../team')
        ->and($endpoint)->not->toContain('?')
        ->and($endpoint)->not->toContain('#');
});

it('percent-encodes a malicious id when the path has a fixed suffix', function (): void {
    $endpoint = (new EndRequest(PATH_INJECTION_PAYLOAD))->resolveEndpoint();

    expect($endpoint)->toBe('/live-streams/..%2Fteam%2Ftokens/end')
        ->and($endpoint)->not->toContain('../team')
        ->and($endpoint)->not->toContain('?')
        ->and($endpoint)->not->toContain('#');
});
