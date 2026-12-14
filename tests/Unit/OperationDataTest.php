<?php

declare(strict_types=1);

use Lakeview\Sdk\Data\OperationData;

it('reads how many Videos and stored files an export holds', function (): void {
    $operation = OperationData::fromJsonApi(['id' => 'exp-1', 'type' => 'exports', 'attributes' => [
        'type' => 'export',
        'status' => 'succeeded',
        'rollup' => ['videos' => 3, 'objects' => 12],
    ]]);

    expect($operation->rollupVideos)->toBe(3)
        ->and($operation->rollupObjects)->toBe(12);
});

it('leaves the export counts null on an Operation that is not an export', function (): void {
    $operation = OperationData::fromJsonApi(['id' => 'op-1', 'type' => 'operations', 'attributes' => [
        'type' => 'transcode',
        'status' => 'running',
    ]]);

    expect($operation->rollupVideos)->toBeNull()
        ->and($operation->rollupObjects)->toBeNull();
});
