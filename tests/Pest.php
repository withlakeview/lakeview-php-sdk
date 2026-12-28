<?php

declare(strict_types=1);

use Lakeview\Sdk\LakeviewConnector;
use Lakeview\Sdk\Tests\TestCase;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

uses(TestCase::class)->in('Feature');

require_once __DIR__.'/Support/uploads.php';

/**
 * Answers every call to Lakeview from now on, whichever client sends it. Replaces the answers given before.
 *
 * @param  array<array-key, MockResponse|callable>  $answers
 */
function fakeLakeview(array $answers): MockClient
{
    MockClient::destroyGlobal();

    return MockClient::global($answers);
}

function fakeConnector(?int $tries = null, ?int $retryInterval = null): LakeviewConnector
{
    $connector = new LakeviewConnector('https://example.test/api/v1', 'tok');
    $connector->tries = $tries ?? $connector->tries;
    $connector->retryInterval = $retryInterval ?? $connector->retryInterval;

    return $connector;
}

/**
 * Every PHP file under a directory, as a path from the repo root, for the arch tests.
 *
 * @return list<string>
 */
function sourceFiles(string $directory = 'src'): array
{
    $root = dirname(__DIR__);
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$directory}", FilesystemIterator::SKIP_DOTS));

    $paths = [];
    foreach ($files as $file) {
        if ($file->getExtension() === 'php') {
            $paths[] = substr($file->getPathname(), strlen($root) + 1);
        }
    }
    sort($paths);

    return $paths;
}
