<?php

declare(strict_types=1);

use Lakeview\Sdk\Data\AddedLiveEventRegistrationData;
use Lakeview\Sdk\Data\CapabilityTestAccountData;
use Lakeview\Sdk\Data\CreatedFolderShareLinkData;
use Lakeview\Sdk\Data\CreatedWatchLinkData;
use Lakeview\Sdk\Data\LiveEventIngestData;
use Lakeview\Sdk\Data\LiveStreamCredentialIngestData;
use Lakeview\Sdk\Data\PublicLinkData;
use Lakeview\Sdk\Data\StudioGuestLinkData;
use Lakeview\Sdk\Data\WebhookEndpointData;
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
    'client token' => [Lakeview::class, '__construct', 'token'],
    'connector token' => [LakeviewConnector::class, '__construct', 'token'],
    'storage PUT URL' => [PresignedStorage::class, 'put', 'url'],
    'part upload URL' => [MultipartUploader::class, 'put', 'url'],
    'created webhook secret' => [WebhookEndpointData::class, '__construct', 'signingSecret'],
    'live stream ingest key' => [LiveStreamCredentialIngestData::class, '__construct', 'streamKey'],
    'live event ingest key' => [LiveEventIngestData::class, '__construct', 'streamKey'],
    'registration join URL' => [AddedLiveEventRegistrationData::class, '__construct', 'joinUrl'],
    'Studio guest link URL' => [StudioGuestLinkData::class, '__construct', 'url'],
    'test account claim URL in capabilities' => [CapabilityTestAccountData::class, '__construct', 'claimUrl'],
    'created watch link URL' => [CreatedWatchLinkData::class, '__construct', 'url'],
    'public link URL' => [PublicLinkData::class, '__construct', 'url'],
    'created folder share link URL' => [CreatedFolderShareLinkData::class, '__construct', 'url'],
    'restream key on add' => [LiveStreamsResource::class, 'addRestreamDestination', 'payload'],
    'restream key on change' => [LiveStreamsResource::class, 'changeRestreamDestination', 'payload'],
    'restream add request' => [AddRestreamDestinationRequest::class, '__construct', 'payload'],
    'restream change request' => [ChangeRestreamDestinationRequest::class, '__construct', 'payload'],
]);
