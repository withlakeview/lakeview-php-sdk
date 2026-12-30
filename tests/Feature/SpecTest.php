<?php

declare(strict_types=1);

use Lakeview\Sdk\Data\FolderData;
use Lakeview\Sdk\Data\VideoData;
use Lakeview\Sdk\Data\VideoSearchMarkupData;
use Lakeview\Sdk\Data\VideoSearchMarkupKeyMomentsData;
use Lakeview\Sdk\Http\ApiRequest;
use Lakeview\Sdk\Lakeview;
use Lakeview\Sdk\LakeviewException;
use Lakeview\Sdk\Tests\Support\OpenApiSpec;
use Saloon\Contracts\Body\HasBody;
use Saloon\Http\Faking\MockResponse;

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

    return new $class(...numberedArguments((new ReflectionClass($class))->getConstructor()));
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

/**
 * The generator keeps no list of names, so a spec that would make it write one name twice, or
 * read a shape nothing here reads yet, has to stop it. Otherwise it writes PHP that is wrong
 * or does not compile, and the first to see it is a caller. When a spec brings a nullable
 * boolean and its reader is written, the second row takes another reader that is missing.
 */
it('stops on a spec it has no rule for', function (Closure $change, string $message): void {
    $root = dirname(__DIR__, 2);
    $api = json_decode((string) file_get_contents($root.'/api.json'), true, flags: JSON_THROW_ON_ERROR);
    $copy = (string) tempnam(sys_get_temp_dir(), 'api');

    try {
        file_put_contents($copy, json_encode($change($api), JSON_THROW_ON_ERROR));
        exec('LAKEVIEW_API_JSON='.escapeshellarg($copy).' '.escapeshellarg(PHP_BINARY).' '.escapeshellarg($root.'/scripts/generate.php').' --check 2>&1', $output, $status);
    } finally {
        @unlink($copy);
    }

    expect($status)->not->toBe(0)
        ->and(implode("\n", $output))->toContain($message);
})->with([
    'two arguments of one name' => [
        function (array $api): array {
            $at = array_search('v1.videos.update', array_column($api['operations'], 'operation_id'), true);
            $api['operations'][$at]['query'][] = ['name' => 'payload', 'required' => false, 'kind' => 'string'];

            return $api;
        },
        'two arguments of v1.videos.update would both be $payload',
    ],
    'a field no reader reads yet' => [
        function (array $api): array {
            $at = array_search('OperationCost', array_column($api['schemas'], 'name'), true);
            $api['schemas'][$at]['fields'][] = ['name' => 'checked', 'required' => true, 'nullable' => true, 'kind' => 'array', 'items' => ['kind' => 'string']];

            return $api;
        },
        'WireAttributes::nullableStringList(), which does not exist yet',
    ],
    'a kind of field it has not seen' => [
        function (array $api): array {
            $at = array_search('OperationCost', array_column($api['schemas'], 'name'), true);
            $api['schemas'][$at]['fields'][] = ['name' => 'checked', 'required' => true, 'kind' => 'tuple'];

            return $api;
        },
        'no rule for the tuple field `checked`',
    ],
]);

it('sends every operation of the spec with its method and path, and each dry run beside it', function (): void {
    OpenApiSpec::fake();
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

        $named = array_map(fn (string $wire): string => str_replace('[]', '', $wire), array_column($operation['query'], 'name'));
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
 * The spec marks each field that holds a credential. Error reporters capture the arguments
 * of a stack trace and a `var_dump()` ends up in a log, so neither shows one; a field without
 * the mark stays readable in both.
 */
it('keeps every field the spec marks as a credential out of dumps and stack-trace arguments', function (): void {
    OpenApiSpec::fake();
    $connector = fakeConnector();
    $hidden = [];

    $check = function (object $data) use (&$check, &$hidden): void {
        expect(print_r($data, true))->not->toContain(OpenApiSpec::CREDENTIAL, $data::class.' prints a credential');

        foreach ((new ReflectionClass($data))->getConstructor()?->getParameters() ?? [] as $parameter) {
            $value = $data->{$parameter->getName()};
            $holds = str_contains((string) json_encode($value), OpenApiSpec::CREDENTIAL);

            // An object or a list may hold a credential in another answer, so only a plain
            // value shows that an argument without one stays readable.
            if ($holds || is_scalar($value)) {
                expect($parameter->getAttributes(SensitiveParameter::class) !== [])->toBe($holds, $data::class.'::$'.$parameter->getName());
            }
            if ($value === OpenApiSpec::CREDENTIAL) {
                $hidden[$data::class.'::$'.$parameter->getName()] = true;
            }
            foreach (is_array($value) ? $value : [$value] as $inside) {
                if (is_object($inside)) {
                    $check($inside);
                }
            }
        }
    };

    foreach (specRequests() as [$request]) {
        $read = $connector->ask($request);
        array_map($check, array_filter(is_array($read) ? $read : [$read], is_object(...)));
    }

    expect($hidden)->toHaveKeys(['Lakeview\\Sdk\\Data\\TestAccountData::$claudeMcpAdd', 'Lakeview\\Sdk\\Data\\PlaybackCaptionsData::$url', 'Lakeview\\Sdk\\Data\\LiveEventIngestData::$streamKey']);
});

/**
 * An error reporter stores the arguments of every call in a stack trace. One Live Event of
 * a list that cannot be read must not put the stream keys of the others there.
 */
it('keeps the credentials of a list out of the stack trace when one of its resources cannot be read', function (): void {
    [$status, $body] = OpenApiSpec::answer('v1.live-events.index');
    $body['data'][] = $body['data'][0];
    unset($body['data'][1]['id']);
    fakeLakeview(['*' => MockResponse::make($body, $status)]);

    try {
        (new Lakeview('https://example.test/api/v1', 'tok'))->liveEvents()->list();
    } catch (LakeviewException $exception) {
    }

    // The error that is thrown and the one it wraps, which has the frames of the read.
    // Only the values an argument holds as plain data count: an object is recorded by reference.
    $values = [];
    $arguments = array_merge(...array_column([...$exception->getTrace(), ...(array) $exception->getPrevious()?->getTrace()], 'args'));
    array_walk_recursive($arguments, function (mixed $value) use (&$values): void {
        $values[] = is_scalar($value) ? (string) $value : '';
    });

    expect($body['data'][0]['attributes']['ingest']['stream_key'])->toBe(OpenApiSpec::CREDENTIAL)
        ->and($exception->kind)->toBe('missing_field')
        ->and($values)->toContain('id')->not->toContain(OpenApiSpec::CREDENTIAL);
});

it('keeps a request body out of stack-trace arguments only when the spec marks a credential in it', function (): void {
    $lakeview = new Lakeview('https://example.test/api/v1', 'tok');
    $sensitive = fn (?ReflectionMethod $method): bool => array_filter(
        $method?->getParameters() ?? [],
        fn (ReflectionParameter $parameter): bool => $parameter->getName() === 'payload' && $parameter->getAttributes(SensitiveParameter::class) !== [],
    ) !== [];
    $marked = [];

    foreach (specRequests() as $name => [$request, $operation, $dryRun]) {
        $body = $operation['body'] ?? ['fields' => []];
        $fields = ($body['kind'] ?? null) === 'ref' ? OpenApiSpec::schemas()[$body['schema']]['fields'] : $body['fields'];
        $secret = array_filter($fields, fn (array $field): bool => $field['secret'] ?? false) !== [];

        expect($sensitive((new ReflectionClass($request))->getConstructor()))->toBe($secret, "the request of {$name}")
            ->and($sensitive(new ReflectionMethod($lakeview->{$operation['resource']}(), $operation['method'].($dryRun ? 'DryRun' : ''))))->toBe($secret, "the method of {$name}");
        if ($secret) {
            $marked[] = $name;
        }
    }

    expect($marked)->toContain('v1.live-streams.restream-destinations.store');
});

/**
 * A caller who retries a write on its own passes the key it used before, so the server
 * applies the write once. Every SDK takes the key on every write; a read sends none.
 */
it('lets the caller set the Idempotency-Key of every write, and of no read', function (): void {
    foreach (specRequests() as $name => [$request, $operation]) {
        $takes = array_filter(
            (new ReflectionClass($request))->getConstructor()?->getParameters() ?? [],
            fn (ReflectionParameter $parameter): bool => $parameter->getName() === 'idempotencyKey',
        ) !== [];

        expect($takes)->toBe($operation['http_method'] !== 'GET', $name);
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
            $place = &$body;
            foreach (explode('.', $key) as $step) {
                $place = &$place[$step];
            }
            $place = $value;
            unset($place);
        }
        fakeLakeview(['*' => MockResponse::make($body, $status)]);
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

/**
 * A page prints `video_object` as JSON-LD, so the SDK hands it on with the keys the API
 * sent: a key the API leaves out, such as `description`, stays out of `json_encode()`.
 */
it("reads a Video's Search markup with the VideoObject as the API sent it", function (): void {
    $example = OpenApiSpec::node(['components', 'schemas', 'VideoResource', 'properties', 'attributes', 'properties', 'search_markup'])['examples'][0];
    unset($example['video_object']['description']);
    [$status, $body] = OpenApiSpec::answer('v1.videos.show');
    $body['data']['attributes']['search_listing'] = true;
    $body['data']['attributes']['search_markup'] = $example;
    fakeLakeview(['*' => MockResponse::make($body, $status)]);

    $video = (new Lakeview('https://example.test/api/v1', 'tok'))->videos()->get('vid-1');

    expect($video->searchListing)->toBeTrue()
        ->and($video->searchMarkup)->toBeInstanceOf(VideoSearchMarkupData::class)
        ->and(json_encode($video->searchMarkup->videoObject))->toBe(json_encode($example['video_object']))
        ->and($video->searchMarkup->videoObject)->not->toHaveKey('description')
        ->and(array_map(fn (VideoSearchMarkupKeyMomentsData $moment): array => [$moment->name, $moment->startOffset, $moment->endOffset], $video->searchMarkup->keyMoments))
        ->toBe([['Create a project', 0, 95], ['Invite your team', 95, 312]]);
});

it('reads a Video whose Search listing is off as one with no Search markup', function (): void {
    [$status, $body] = OpenApiSpec::answer('v1.videos.show');
    $body['data']['attributes']['search_listing'] = false;
    $body['data']['attributes']['search_markup'] = null;
    fakeLakeview(['*' => MockResponse::make($body, $status)]);

    $video = (new Lakeview('https://example.test/api/v1', 'tok'))->videos()->get('vid-1');

    expect($video->searchListing)->toBeFalse()
        ->and($video->searchMarkup)->toBeNull();
});

it('reads empty values for Video fields an older server leaves out', function (): void {
    [$status, $body] = OpenApiSpec::answer('v1.videos.show');
    unset($body['data']['attributes']['search_listing'], $body['data']['attributes']['status']);
    fakeLakeview(['*' => MockResponse::make($body, $status)]);

    $video = (new Lakeview('https://example.test/api/v1', 'tok'))->videos()->get('vid-1');

    expect($video->searchListing)->toBeFalse()
        ->and($video->status)->toBe('');
});

it('reads an Export Manifest without skipped as an empty list of skipped Videos', function (): void {
    [$status, $body] = OpenApiSpec::answer('v1.videos.export');
    unset($body['data']['attributes']['skipped'], $body['data']['attributes']['counts']);
    fakeLakeview(['*' => MockResponse::make($body, $status)]);

    $manifest = (new Lakeview('https://example.test/api/v1', 'tok'))->exports()->manifestForVideo('vid-1');

    expect($manifest->skipped)->toBe([])
        ->and($manifest->counts->videos)->toBe(0);
});

it('returns the updated Video when the server sends a null status', function (): void {
    [$status, $body] = OpenApiSpec::answer('v1.videos.update');
    unset($body['data']['attributes']['tags'], $body['data']['meta']);
    $body['data']['attributes']['status'] = null;
    fakeLakeview(['*' => MockResponse::make($body, $status)]);

    $video = (new Lakeview('https://example.test/api/v1', 'tok'))->videos()->update('vid-1', ['title' => 'Lake']);

    expect($video->id)->toBe($body['data']['id'])
        ->and($video->status)->toBe('')
        ->and($video->tags)->toBe([])
        ->and($video->availableActions)->toBe([]);
});

it('names the missing data or id in a Video answer', function (array $body, string $field): void {
    fakeLakeview(['*' => MockResponse::make($body, 200)]);
    $lakeview = new Lakeview('https://example.test/api/v1', 'tok');

    expect(fn (): VideoData => $lakeview->videos()->get('vid-1'))->toThrow(function (LakeviewException $exception) use ($field): void {
        expect($exception->kind)->toBe('missing_field')
            ->and($exception->field)->toBe($field)
            ->and($exception->status)->toBe(200)
            ->and($exception->retryable)->toBeFalse();
    });
})->with([
    'no data' => [[], 'data'],
    'no id' => [['data' => ['type' => 'videos']], 'id'],
]);
