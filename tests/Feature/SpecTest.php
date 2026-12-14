<?php

declare(strict_types=1);

use Lakeview\Sdk\Concerns\PreviewsCost;
use Lakeview\Sdk\Data\CapabilitiesData;
use Lakeview\Sdk\Data\FolderData;
use Lakeview\Sdk\Data\SearchResultData;
use Lakeview\Sdk\Data\UploadPlan;
use Lakeview\Sdk\Exceptions\LakeviewRequestException;
use Lakeview\Sdk\Facades\Lakeview;
use Lakeview\Sdk\Http\ProducesDto;
use Lakeview\Sdk\Requests\Folders\ListFoldersRequest;
use Lakeview\Sdk\Requests\Videos\GetVideoRequest;
use Lakeview\Sdk\Requests\Videos\ListVideosRequest;
use Lakeview\Sdk\Tests\Support\OpenApiSpec;
use Lakeview\Sdk\Tests\Support\RequestClasses;
use Saloon\Contracts\Body\HasBody;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\Request;

/**
 * api.json is the SDK hub's reading of the API spec. scripts/generate.php writes most
 * request, Data and resource code from it and a little is written by hand. These tests hold
 * all of it to the spec: every request is sent and the spec's own answer is read back, so
 * a hand-written class cannot drift from the spec either.
 */

/**
 * @return list<array{operation_id: string, http_method: string, path: string, dry_run: bool, query: list<array{name: string}>, body?: array<string, mixed>}>
 */
function specOperations(): array
{
    $api = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/api.json'), true, flags: JSON_THROW_ON_ERROR);

    return $api['operations'];
}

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
 * Builds a request with `arg0`, `arg1` for its string arguments in order, so the endpoint
 * shows which argument lands in which place of the path, and every optional string
 * filter is sent.
 *
 * @param  class-string<Request>  $class
 */
function requestWithNumberedArguments(string $class): Request
{
    $arguments = [];

    foreach (new ReflectionClass($class)->getConstructor()?->getParameters() ?? [] as $index => $parameter) {
        $type = $parameter->getType();

        $arguments[] = match (true) {
            $type instanceof ReflectionNamedType && $type->getName() === 'string' => 'arg'.$index,
            $parameter->isDefaultValueAvailable() => $parameter->getDefaultValue(),
            $type instanceof ReflectionNamedType && $type->getName() === 'array' => [],
            default => null,
        };
    }

    return new $class(...$arguments);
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
    $expected = [];
    foreach (specOperations() as $operation) {
        $expected[numberedSignature($operation['http_method'], $operation['path'])] = $operation['dry_run'] ? ['dry run', 'request'] : ['request'];
    }

    $sent = [];
    foreach (RequestClasses::all() as $class => $method) {
        $signature = $method->value.' '.requestWithNumberedArguments($class)->resolveEndpoint();
        $sent[$signature][] = in_array(PreviewsCost::class, class_uses($class), true) ? 'dry run' : 'request';
        sort($sent[$signature]);
    }

    ksort($expected);
    ksort($sent);

    expect($sent)->toBe($expected);
});

it('sends a body only where the spec takes one, and only query parameters the spec names', function (): void {
    $operations = [];
    foreach (specOperations() as $operation) {
        $operations[numberedSignature($operation['http_method'], $operation['path'])] = $operation;
    }

    foreach (array_keys(RequestClasses::all()) as $class) {
        $request = requestWithNumberedArguments($class);
        $operation = $operations[$request->getMethod()->value.' '.$request->resolveEndpoint()];

        expect($request instanceof HasBody)->toBe(isset($operation['body']), "{$class} and the body of {$operation['operation_id']}");

        // `include` is described only in the spec's introduction, so no operation lists it.
        $named = [...array_column($operation['query'], 'name'), 'include'];
        expect(array_diff(array_keys($request->query()->all()), $named))->toBe([], "{$class} sends a query parameter {$operation['operation_id']} does not have");
    }
});

it("sends every request and reads the spec's answer for it", function (): void {
    OpenApiSpec::fake();
    $connector = fakeConnector();

    foreach (array_keys(RequestClasses::all()) as $class) {
        $request = requestWithNumberedArguments($class);
        $response = $connector->send($request);

        expect($response->successful())->toBeTrue($class);
        if (! $request instanceof ProducesDto) {
            continue;
        }

        $read = $request->createDtoFromResponse($response);
        if (is_array($read)) {
            expect($read)->not->toBeEmpty($class);
        }
        foreach (is_array($read) ? $read : [$read] as $item) {
            expect($item)->toBeObject($class);
        }
    }
});

it('has a method for every name in names.json, and each generated method sends its operation', function (): void {
    $mock = OpenApiSpec::fake();

    foreach (OpenApiSpec::operations() as $id => $operation) {
        foreach ([$operation['resource'].'.'.$operation['method'], ...$operation['also']] as $name) {
            [$resource, $method] = explode('.', $name);
            expect(method_exists(Lakeview::{$resource}(), $method))->toBeTrue("Lakeview::{$resource}()->{$method}() of {$id} is missing");
        }

        $method = new ReflectionMethod(Lakeview::{$operation['resource']}(), $operation['method']);
        if (! str_contains((string) $method->getFileName(), '/Resources/Generated/')) {
            continue;
        }

        $arguments = [];
        foreach ($method->getParameters() as $index => $parameter) {
            $arguments[] = match (true) {
                $parameter->isDefaultValueAvailable() => $parameter->getDefaultValue(),
                (string) $parameter->getType() === 'array' => [],
                default => 'id-'.$index,
            };
        }
        $method->invokeArgs(Lakeview::{$operation['resource']}(), $arguments);

        $sent = $mock->getLastPendingRequest();
        $path = (string) preg_replace('#^.*?/api/v1#', '', (string) parse_url((string) $sent?->getUrl(), PHP_URL_PATH));
        expect(OpenApiSpec::operationAt((string) $sent?->getMethod()->value, $path))->toBe($id);
    }
});

it('reads every attribute of a model in a Data class written by hand: without one, the read differs or throws', function (): void {
    $connector = fakeConnector();
    $checked = [];

    foreach (array_keys(RequestClasses::all()) as $class) {
        $request = requestWithNumberedArguments($class);
        if (! $request instanceof ProducesDto || in_array(PreviewsCost::class, class_uses($class), true)) {
            continue;
        }

        [$status, $body] = OpenApiSpec::answer(OpenApiSpec::operationAt($request->getMethod()->value, $request->resolveEndpoint()));
        if (! isset($body['data'])) {
            continue;
        }
        $read = function (array $body) use ($connector, $request, $status): string {
            $connector->withMockClient(new MockClient([MockResponse::make($body, $status)]));
            try {
                return serialize($request->createDtoFromResponse($connector->send($request)));
            } catch (LakeviewRequestException $exception) {
                return $exception::class;
            }
        };

        $whole = $request->createDtoFromResponse($connector->withMockClient(new MockClient([MockResponse::make($body, $status)]))->send($request));
        $item = is_array($whole) ? $whole[0] : $whole;
        $generated = str_contains((string) file_get_contents((string) new ReflectionClass($item)->getFileName()), "\n// Generated by ");
        if ($generated) {
            continue;
        }

        $one = array_is_list($body['data']) ? ['data', 0] : ['data'];
        $one = is_array(data_get($body, [...$one, 'attributes'])) ? [...$one, 'attributes'] : $one;
        foreach (array_keys(data_get($body, $one)) as $attribute) {
            $without = $body;
            data_forget($without, [...$one, $attribute]);
            data_forget($without, ['meta', $attribute]);
            $asNull = $body;
            data_set($asNull, [...$one, $attribute], null);

            expect($read($without) !== $read($body) || $read($asNull) !== $read($body))
                ->toBeTrue($item::class." does not read `{$attribute}` in the answer to {$class}");
            $checked[$item::class] = true;
        }
    }

    ksort($checked);
    expect(array_keys($checked))->toBe([CapabilitiesData::class, SearchResultData::class, UploadPlan::class]);
});

it("reads the fields of a resource's own meta from the spec's answer", function (): void {
    OpenApiSpec::fake();
    $connector = fakeConnector();
    $read = fn (string $class): mixed => ($request = requestWithNumberedArguments($class))->createDtoFromResponse($connector->send($request));

    // The fake fills every field the spec describes, so each value comes from the resource's
    // own `meta` in the answer.
    expect($read(GetVideoRequest::class)->availableActions)->not->toBeEmpty()->each->toBeString()
        ->and($read(ListVideosRequest::class)[0]->availableActions)->not->toBeEmpty()
        ->and($read(ListFoldersRequest::class)[0]->videosCount)->toBeInt();
});

it('reads a Folder without a meta of its own as one with no count', function (): void {
    $folder = FolderData::fromJsonApi(['id' => '7', 'type' => 'folders', 'attributes' => [
        'team_id' => '3', 'name' => 'Launch', 'parent_id' => null, 'created_at' => '2026-01-15T10:30:00.000000Z', 'updated_at' => '2026-01-16T08:00:00.000000Z',
    ]]);

    expect($folder->videosCount)->toBeNull();
});
