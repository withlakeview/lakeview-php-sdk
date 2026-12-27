<?php

declare(strict_types=1);

use Lakeview\Sdk\Http\PresignedStorage;
use Lakeview\Sdk\Lakeview;
use Lakeview\Sdk\LakeviewConnector;
use Lakeview\Sdk\Upload\MultipartUploader;

it('hides credentials from stack-trace arguments, which error reporters capture', function (string $class, string $method, string $parameter): void {
    $reflected = collect((new ReflectionMethod($class, $method))->getParameters())
        ->firstOrFail(fn (ReflectionParameter $candidate): bool => $candidate->getName() === $parameter);

    expect($reflected->getAttributes(SensitiveParameter::class))->toHaveCount(1);
})->with([
    'client token' => [Lakeview::class, '__construct', 'token'],
    'connector token' => [LakeviewConnector::class, '__construct', 'token'],
    'storage PUT URL' => [PresignedStorage::class, 'put', 'url'],
    'part upload URL' => [MultipartUploader::class, 'put', 'url'],
]);
