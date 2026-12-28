<?php

declare(strict_types=1);

use Lakeview\Sdk\Http\PresignedStorage;
use Lakeview\Sdk\Lakeview;
use Lakeview\Sdk\LakeviewConnector;
use Lakeview\Sdk\Upload\MultipartUploader;
use Lakeview\Sdk\Webhook;

it('hides credentials from stack-trace arguments, which error reporters capture', function (string $class, string $method, string $parameter): void {
    $reflected = new ReflectionParameter([$class, $method], $parameter);

    expect($reflected->getAttributes(SensitiveParameter::class))->toHaveCount(1);
})->with([
    'client token' => [Lakeview::class, '__construct', 'token'],
    'connector token' => [LakeviewConnector::class, '__construct', 'token'],
    'webhook secrets' => [Webhook::class, 'verify', 'secrets'],
    'storage PUT URL' => [PresignedStorage::class, 'put', 'url'],
    'part upload URL' => [MultipartUploader::class, 'put', 'url'],
]);
