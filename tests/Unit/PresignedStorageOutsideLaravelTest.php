<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Utils;
use Illuminate\Support\Facades\Facade;
use Lakeview\Sdk\Http\PresignedStorage;

// A script that builds the client itself has no Laravel application, so nothing stands behind
// the Http facade. There is also nothing to fake a request with, so storage is a local server.

/** @return array{resource, string} The server process and its address. */
function startStorageServer(): array
{
    $probe = stream_socket_server('tcp://127.0.0.1:0');
    $address = stream_socket_get_name($probe, false);
    fclose($probe);

    $server = proc_open(
        [PHP_BINARY, '-S', $address, __DIR__.'/../Support/storage-server.php'],
        [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
        $pipes,
    );

    for ($tries = 0; $tries < 100; $tries++) {
        $connection = @stream_socket_client("tcp://{$address}", timeout: 0.1);

        if ($connection !== false) {
            fclose($connection);

            return [$server, $address];
        }

        usleep(50_000);
    }

    proc_terminate($server);

    throw new RuntimeException('The storage server did not start.');
}

it('uploads a part with no Laravel application booted', function (): void {
    Facade::clearResolvedInstances();
    Facade::setFacadeApplication(null);
    [$server, $address] = startStorageServer();

    try {
        $etag = PresignedStorage::put("http://{$address}/parts/1?X-Amz-Signature=deadbeef", Utils::streamFor('part body'), 9);
    } finally {
        proc_terminate($server);
        proc_close($server);
    }

    expect($etag)->toBe('"'.md5('part body').'"');
});
