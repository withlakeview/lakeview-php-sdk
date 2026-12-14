<?php

declare(strict_types=1);

use Lakeview\Sdk\Data\FolderData;
use Lakeview\Sdk\Http\ApiRequest;
use Lakeview\Sdk\Lakeview;
use Lakeview\Sdk\Tests\Support\OpenApiSpec;
use Saloon\Contracts\Body\HasBody;
use Saloon\Http\Faking\MockResponse;
use Saloon\Laravel\Facades\Saloon;

/**
 * api.json is the SDK hub's reading of the API spec, and scripts/generate.php writes every
 * request, Data class and resource method from it. These tests hold what it wrote to the
 * spec: every request is sent and the spec's own answer is read back.
 */

/**
 * The method and path of an operation, with `arg0`, `arg1` for its path parameters in order.
 */
function numberedSignature(string $method, string $path): string
{
    $index = 0;
    $numbered = preg_replace_callback('/\{\w+\}/', function () use (&$index): string {
        return 'arg'.$index++;
    }, $path);

    return "{$method} {$numbered}";
}

/**
 * Gives `arg0`, `arg1` to the string arguments in order, so the endpoint shows which
 * argument lands in which place of the path, and every optional string filter is sent.
 *
 * @return list<mixed>
 */
function numberedArguments(?ReflectionMethod $method): array
{
    $arguments = [];

    foreach ($method?->getParameters() ?? [] as $index => $parameter) {
        $type = $parameter->getType();

        $arguments[] = match (true) {
            $type instanceof ReflectionNamedType && $type->getName() === 'string' => 'arg'.$index,
            $parameter->isDefaultValueAvailable() => $parameter->getDefaultValue(),
            default => [],
        };
    }

    return $arguments;
}

/**
 * The request of an operation, or of its dry run.
 *
 * @param  array<string, mixed>  $operation
 * @return ApiRequest<mixed>
 */
function requestOf(array $operation, bool $dryRun = false): ApiRequest
{
    $class = 'Lakeview\\Sdk\\Requests\\'.ucfirst((string) $operation['resource']).'\\'.ucfirst((string) $operation['method']).($dryRun ? 'DryRun' : '').'Request';

    return new $class(...numberedArguments(new ReflectionClass($class)->getConstructor()));
}

/**
 * Every request the spec has: one per operation, and one more for each dry run.
 *
 * @return array<string, array{ApiRequest<mixed>, array<string, mixed>, bool}> The request, its operation, and whether it is the dry run.
 */
function specRequests(): array
{
    $requests = [];
    foreach (OpenApiSpec::operations() as $id => $operation) {
        $requests[$id] = [requestOf($operation), $operation, false];
        if ($operation['dry_run']) {
            $requests[$id.' as a dry run'] = [requestOf($operation, true), $operation, true];
        }
    }

    return $requests;
}

it('writes the generated request and Data classes as api.json gives them', function (): void {
    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(dirname(__DIR__, 2).'/scripts/generate.php').' --check 2>&1', $output, $status);

    expect($status)->toBe(0, implode("\n", $output));
});

it('names a generated file api.json no longer produces', function (): void {
    $root = dirname(__DIR__, 2);
    $leftover = $root.'/src/Data/LeftoverCheckData.php';
    $header = (string) preg_replace('/(Do not edit\.\n\ndeclare\(strict_types=1\);\n\n).*/s', '$1', (string) file_get_contents($root.'/src/Data/FolderData.php'));

    try {
        file_put_contents($leftover, $header."namespace Lakeview\\Sdk\\Data;\n");
        exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($root.'/scripts/generate.php').' --check 2>&1', $output, $status);
    } finally {
        @unlink($leftover);
    }

    expect($status)->toBe(1)
        ->and(implode("\n", $output))->toContain('src/Data/LeftoverCheckData.php is a generated file api.json no longer produces');
});

it('sends every operation of the spec with its method and path, and each dry run beside it', function (): void {
    $connector = fakeConnector();

    foreach (specRequests() as $name => [$request, $operation, $dryRun]) {
        $pending = $connector->createPendingRequest($request);

        expect($request->getMethod()->value.' '.$request->resolveEndpoint())->toBe(numberedSignature($operation['http_method'], $operation['path']), $name)
            ->and($pending->headers()->get('Prefer'))->toBe($dryRun ? 'dry-run' : null, $name);
    }
});

it('sends a body only where the spec takes one, and only query parameters the spec names', function (): void {
    foreach (specRequests() as $name => [$request, $operation]) {
        expect($request instanceof HasBody)->toBe(isset($operation['body']), "the body of {$name}");

        // The spec does not list `include` as a query parameter of any operation.
        $named = [...array_map(fn (string $wire): string => str_replace('[]', '', $wire), array_column($operation['query'], 'name')), 'include'];
        expect(array_diff(array_keys($request->query()->all()), $named))->toBe([], "{$name} sends a query parameter the spec does not have");
    }
});

it("sends every request and reads the spec's answer for it", function (): void {
    OpenApiSpec::fake();
    $connector = fakeConnector();

    foreach (specRequests() as $name => [$request, $operation, $dryRun]) {
        $read = $connector->ask($request);
        $answer = $operation[$dryRun ? 'dry_run_answer' : 'answer'] ?? null;

        if ($answer === null) {
            expect($read)->toBeNull($name);

            continue;
        }

        $model = 'Lakeview\\Sdk\\Data\\'.preg_replace('/Resource$/', '', (string) $answer['model']).'Data';
        if ($answer['form'] === 'one') {
            expect($read)->toBeInstanceOf($model, $name);

            continue;
        }
        expect($read)->not->toBeEmpty($name)->each->toBeInstanceOf($model);
    }
});

/**
 * `names.json` is what keeps one operation under one name in every SDK, so each row has
 * to name a method that exists here and sends that operation.
 */
it('has a method for every name in names.json, and each method sends its operation', function (): void {
    $mock = OpenApiSpec::fake();
    $lakeview = new Lakeview('https://example.test/api/v1', 'tok');
    $rows = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/names.json'), true, flags: JSON_THROW_ON_ERROR);

    $specOperations = [];
    foreach (OpenApiSpec::spec()['paths'] as $methods) {
        $specOperations = [...$specOperations, ...array_column(array_filter($methods, is_array(...)), 'operationId')];
    }
    sort($specOperations);
    $named = array_column($rows, 'operation_id');
    sort($named);
    expect($named)->toBe($specOperations);

    foreach ($rows as $row) {
        $name = "{$row['resource']}()->{$row['method']}()";
        expect(method_exists($lakeview, $row['resource']) && method_exists($lakeview->{$row['resource']}(), $row['method']))->toBeTrue("{$name} of {$row['operation_id']} is missing");

        $methods = [$row['method'], ...(OpenApiSpec::operations()[$row['operation_id']]['dry_run'] ? [$row['method'].'DryRun'] : [])];
        foreach ($methods as $method) {
            $resource = $lakeview->{$row['resource']}();
            $resource->{$method}(...numberedArguments(new ReflectionMethod($resource, $method)));

            $sent = $mock->getLastPendingRequest();
            $path = (string) preg_replace('#^.*?/api/v1#', '', (string) parse_url((string) $sent?->getUrl(), PHP_URL_PATH));
            expect(OpenApiSpec::operationAt((string) $sent?->getMethod()->value, $path))->toBe($row['operation_id'], $name)
                ->and($sent?->headers()->get('Prefer'))->toBe($method === $row['method'] ? null : 'dry-run', $name);
        }
    }
});

it('pages only reads, so a write is never sent again by a pager', function (): void {
    $lakeview = new Lakeview('https://example.test/api/v1', 'tok');
    $paging = [];

    foreach (OpenApiSpec::operations() as $operation) {
        if ($operation['http_method'] === 'GET') {
            continue;
        }
        foreach ([$operation['method'], ...($operation['dry_run'] ? [$operation['method'].'DryRun'] : [])] as $name) {
            $method = new ReflectionMethod($lakeview->{$operation['resource']}(), $name);
            $body = implode('', array_slice((array) file((string) $method->getFileName()), $method->getStartLine(), $method->getEndLine() - $method->getStartLine()));
            if (preg_match('/->(pages|cursorPages)\(/', $body) === 1) {
                $paging[] = "{$operation['resource']}()->{$name}()";
            }
        }
    }

    expect($paging)->toBe([]);
});

it("reads the fields of a resource's own meta from the spec's answer", function (): void {
    OpenApiSpec::fake();
    $lakeview = new Lakeview('https://example.test/api/v1', 'tok');

    // The fake fills every field the spec describes, so each value comes from the resource's
    // own `meta` in the answer.
    expect($lakeview->videos()->get('vid-1')->availableActions)->not->toBeEmpty()->each->toBeString()
        ->and($lakeview->videos()->list()[0]->availableActions)->not->toBeEmpty()
        ->and($lakeview->folders()->list()[0]->videosCount)->toBeInt();
});

it('reads a Folder without a meta of its own as one with no count', function (): void {
    $folder = FolderData::fromJsonApi(['id' => '7', 'type' => 'folders', 'attributes' => [
        'team_id' => '3', 'name' => 'Launch', 'parent_id' => null, 'created_at' => '2026-01-15T10:30:00.000000Z', 'updated_at' => '2026-01-16T08:00:00.000000Z',
    ]]);

    expect($folder->videosCount)->toBeNull();
});

it('reads the resources a relationship names from the included ones of the answer', function (): void {
    $answer = function (string $operationId, array $changes): void {
        [$status, $body] = OpenApiSpec::answer($operationId);
        foreach ($changes as $key => $value) {
            data_set($body, $key, $value);
        }
        Saloon::fake(['*' => MockResponse::make($body, $status)]);
    };
    $lakeview = new Lakeview('https://example.test/api/v1', 'tok');

    $rendition = OpenApiSpec::answer('v1.videos.renditions.index')[1]['data'][0];
    $answer('v1.videos.show', [
        'data.relationships.renditions.data' => [['type' => 'renditions', 'id' => $rendition['id']], ['type' => 'renditions', 'id' => 'not-included']],
        'included' => [$rendition, ['type' => 'webhook-endpoints', 'id' => $rendition['id']]],
    ]);
    $video = $lakeview->videos()->get('vid-1');
    expect($video->renditions)->toHaveCount(1)
        ->and($video->renditions[0]->id)->toBe($rendition['id']);

    $subfolder = OpenApiSpec::answer('v1.folders.show')[1]['data'];
    $subfolder['id'] = 'fol-2';
    $inFolder = OpenApiSpec::answer('v1.videos.show')[1]['data'];
    $answer('v1.folders.show', [
        'data.relationships' => ['subfolders' => ['data' => [['type' => 'folders', 'id' => 'fol-2']]], 'videos' => ['data' => [['type' => 'videos', 'id' => $inFolder['id']]]]],
        'included' => [$subfolder, $inFolder],
    ]);
    $folder = $lakeview->folders()->get('fol-1');
    expect(array_column($folder->subfolders, 'id'))->toBe(['fol-2'])
        ->and(array_column($folder->videos, 'id'))->toBe([$inFolder['id']]);
});
