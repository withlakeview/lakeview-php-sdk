<?php

declare(strict_types=1);

use Lakeview\Sdk\Concerns\PreviewsCost;
use Lakeview\Sdk\Tests\Support\RequestClasses;
use Saloon\Contracts\Body\HasBody;
use Saloon\Http\Request;

/**
 * api.json is the SDK hub's reading of the API spec. scripts/generate.php writes most
 * request and Data classes from it and a few are written by hand. These tests hold every
 * one to api.json, so a hand-written class cannot drift from the spec either.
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

it('reads every attribute of a model in the Data class written by hand for it', function (): void {
    $api = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/api.json'), true, flags: JSON_THROW_ON_ERROR);
    $schemas = array_column($api['schemas'], null, 'name');

    $handWritten = [
        'CapabilityResource' => 'CapabilityData',
        'ExportOperationResource' => 'OperationData',
        'FolderResource' => 'FolderData',
        'ImportOperationResource' => 'ImportData',
        'LiveEventResource' => 'LiveEventData',
        'LiveStreamCredentialResource' => 'LiveStreamData',
        'LiveStreamResource' => 'LiveStreamData',
        'OperationResource' => 'OperationData',
        'ScreeningPlaybackResource' => 'ScreeningPlaybackData',
        'ScreeningResource' => 'ScreeningData',
        'TeamUsageResource' => 'UsageStatsData',
        'VideoResource' => 'VideoData',
    ];

    // OperationData has no property for an export's counts of Videos and objects.
    $notRead = ['ExportOperationResource' => ['rollup']];

    foreach ($handWritten as $model => $class) {
        $source = (string) file_get_contents(dirname(__DIR__, 2)."/src/Data/{$class}.php");
        expect(str_contains($source, 'Generated by'))->toBeFalse("{$class} is generated, so it does not belong in this list");

        $attributes = array_column($schemas[$model]['fields'], null, 'name')['attributes']['fields'];
        foreach (array_diff(array_column($attributes, 'name'), $notRead[$model] ?? []) as $attribute) {
            expect(str_contains($source, "'{$attribute}'"))->toBeTrue("{$class} does not read `{$attribute}` of {$model}");
        }
    }
});
