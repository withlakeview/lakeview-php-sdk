<?php

declare(strict_types=1);

use Lakeview\Sdk\LakeviewConnector;
use Lakeview\Sdk\Tests\Support\OpenApiSpec;
use Lakeview\Sdk\Tests\TestCase;

uses(TestCase::class)->in('Feature');

expect()->extend('toMatchResponseSchema', function (string $method, string $path, int $status): object {
    $result = OpenApiSpec::validateResponse($this->value, $method, $path, $status);

    expect($result->isValid())->toBeTrue(OpenApiSpec::explain($result));

    return $this;
});

require_once __DIR__.'/Support/team.php';
require_once __DIR__.'/Support/exports.php';
require_once __DIR__.'/Support/fieldSchemas.php';
require_once __DIR__.'/Support/folders.php';
require_once __DIR__.'/Support/live.php';
require_once __DIR__.'/Support/liveEvents.php';
require_once __DIR__.'/Support/restream.php';
require_once __DIR__.'/Support/stats.php';
require_once __DIR__.'/Support/uploads.php';
require_once __DIR__.'/Support/videos.php';
require_once __DIR__.'/Support/webhooks.php';

function fakeConnector(?int $tries = null, ?int $retryInterval = null): LakeviewConnector
{
    $connector = new LakeviewConnector('https://example.test/api/v1', 'tok');
    $connector->tries = $tries ?? $connector->tries;
    $connector->retryInterval = $retryInterval ?? $connector->retryInterval;

    return $connector;
}

/**
 * @param  list<array<string, mixed>>  $items
 * @param  ?int  $total  The size of the whole list; without it, the items on this page.
 * @return array<string, mixed>
 */
function listPage(array $items, int $page, int $lastPage, string $path, ?int $total = null): array
{
    return [
        'data' => $items,
        'links' => ['first' => null, 'last' => null, 'prev' => null, 'next' => null],
        'meta' => [
            'current_page' => $page,
            'from' => $items === [] ? null : 1,
            'last_page' => $lastPage,
            'links' => [],
            'path' => $path,
            'per_page' => 25,
            'to' => $items === [] ? null : count($items),
            'total' => $total ?? count($items),
        ],
    ];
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
