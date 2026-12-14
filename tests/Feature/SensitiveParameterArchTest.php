<?php

declare(strict_types=1);

use Lakeview\Sdk\Data\CapabilitiesTestAccountData;
use Lakeview\Sdk\Data\FolderShareLinkData;
use Lakeview\Sdk\Data\LiveEventData;
use Lakeview\Sdk\Data\LiveEventRegistrationData;
use Lakeview\Sdk\Data\LiveStreamData;
use Lakeview\Sdk\Data\PublicLinkData;
use Lakeview\Sdk\Data\StudioGuestLinkData;
use Lakeview\Sdk\Data\WatchLinkData;
use Lakeview\Sdk\Data\WebhookEndpointData;
use Lakeview\Sdk\Data\WebhookSecretData;
use Lakeview\Sdk\Export\ExportDownloader;
use Lakeview\Sdk\Http\PresignedStorage;
use Lakeview\Sdk\Lakeview;
use Lakeview\Sdk\LakeviewConnector;
use Lakeview\Sdk\Requests\LiveStreams\AddRestreamDestinationRequest;
use Lakeview\Sdk\Requests\LiveStreams\ChangeRestreamDestinationRequest;
use Lakeview\Sdk\Resources\LiveStreamsResource;
use Lakeview\Sdk\Upload\MultipartUploader;

it('hides credentials from stack-trace arguments, which error reporters capture', function (string $class, string $method, string $parameter): void {
    $reflected = collect(new ReflectionMethod($class, $method)->getParameters())
        ->firstOrFail(fn (ReflectionParameter $candidate): bool => $candidate->getName() === $parameter);

    expect($reflected->getAttributes(SensitiveParameter::class))->toHaveCount(1);
})->with([
    'facade token' => [Lakeview::class, '__construct', 'token'],
    'connector token' => [LakeviewConnector::class, '__construct', 'token'],
    'storage PUT URL' => [PresignedStorage::class, 'put', 'url'],
    'storage GET URL' => [PresignedStorage::class, 'get', 'url'],
    'part upload URL' => [MultipartUploader::class, 'putWithRetry', 'url'],
    'export object URLs' => [ExportDownloader::class, 'downloadWithRetry', 'urls'],
    'created webhook secret' => [WebhookEndpointData::class, '__construct', 'signingSecret'],
    'rotated webhook secret' => [WebhookSecretData::class, '__construct', 'signingSecret'],
    'live ingest key' => [LiveStreamData::class, '__construct', 'ingestStreamKey'],
    'live event ingest key' => [LiveEventData::class, '__construct', 'ingestStreamKey'],
    'registration join URL' => [LiveEventRegistrationData::class, '__construct', 'joinUrl'],
    'Studio guest link URL' => [StudioGuestLinkData::class, '__construct', 'url'],
    'test account claim URL in capabilities' => [CapabilitiesTestAccountData::class, '__construct', 'claimUrl'],
    'created watch link URL' => [WatchLinkData::class, '__construct', 'url'],
    'public link URL' => [PublicLinkData::class, '__construct', 'url'],
    'created folder share link URL' => [FolderShareLinkData::class, '__construct', 'url'],
    'restream key on add' => [LiveStreamsResource::class, 'addRestreamDestination', 'payload'],
    'restream key on change' => [LiveStreamsResource::class, 'changeRestreamDestination', 'payload'],
    'restream add request' => [AddRestreamDestinationRequest::class, '__construct', 'payload'],
    'restream change request' => [ChangeRestreamDestinationRequest::class, '__construct', 'payload'],
]);
