<?php

declare(strict_types=1);

// Runs scripts/generate.php in a scratch folder, on an api.json with one resource whose
// only attribute is the field under test, and reads the Data class it writes. The
// generator looks in src/Data/WireAttributes.php for each reader it writes a call to,
// so that file is copied beside it.

/**
 * The generated PHP of the resource's Data class.
 *
 * @param  array<string, mixed>  $field
 */
function generatedThingData(array $field): string
{
    $scratch = sys_get_temp_dir().'/lakeview-generate-'.bin2hex(random_bytes(6));
    mkdir("{$scratch}/scripts", recursive: true);
    mkdir("{$scratch}/src/Data", recursive: true);
    copy(dirname(__DIR__, 2).'/scripts/generate.php', "{$scratch}/scripts/generate.php");
    copy(dirname(__DIR__, 2).'/src/Data/WireAttributes.php', "{$scratch}/src/Data/WireAttributes.php");
    file_put_contents("{$scratch}/api.json", json_encode([
        'resource_types' => [['type' => 'things', 'schema' => 'ThingResource']],
        'schemas' => [[
            'name' => 'ThingResource',
            'kind' => 'object',
            'fields' => [
                ['name' => 'id', 'required' => true, 'kind' => 'string'],
                ['name' => 'type', 'required' => true, 'kind' => 'string'],
                ['name' => 'attributes', 'required' => true, 'kind' => 'object', 'fields' => [$field]],
            ],
            'resource' => ['type' => 'things', 'relationships' => []],
        ], [
            // The generator also writes the error codes, so the API must have one.
            'name' => 'ApiError',
            'kind' => 'object',
            'fields' => [['name' => 'errors', 'required' => true, 'kind' => 'array', 'items' => ['kind' => 'object', 'fields' => [
                ['name' => 'code', 'required' => true, 'kind' => 'string', 'enum' => ['forbidden']],
            ]]]],
        ]],
        'operations' => [],
    ], JSON_THROW_ON_ERROR));

    try {
        exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg("{$scratch}/scripts/generate.php").' 2>&1', $output, $status);
        expect($status)->toBe(0, implode("\n", $output));

        return (string) file_get_contents("{$scratch}/src/Data/ThingData.php");
    } finally {
        exec('rm -rf '.escapeshellarg($scratch));
    }
}

/**
 * @param  list<string>  $keys
 * @return list<array<string, mixed>>
 */
function stringFields(array $keys): array
{
    return array_map(fn (string $key): array => ['name' => $key, 'required' => true, 'kind' => 'string'], $keys);
}

it('writes a Data class for an object whose keys can all be PHP property names', function (array $field, string $property): void {
    expect(generatedThingData($field))->toContain($property);
})->with([
    'snake_case keys' => [['name' => 'poster', 'required' => true, 'kind' => 'object', 'fields' => stringFields(['thumbnail_url'])], 'public ThingPosterData $poster'],
    'camelCase keys' => [['name' => 'poster', 'required' => true, 'kind' => 'object', 'fields' => stringFields(['thumbnailUrl'])], 'public ThingPosterData $poster'],
    'camelCase keys in list items' => [['name' => 'posters', 'required' => true, 'kind' => 'array', 'items' => ['kind' => 'object', 'fields' => stringFields(['thumbnailUrl'])]], '@param  list<ThingPostersData>  $posters'],
]);

it('reads an object with a key that cannot be a PHP property name as the array the API sent', function (array $field, string $property): void {
    expect(generatedThingData($field))->toContain($property);
})->with([
    'a key that starts with @' => [['name' => 'poster', 'required' => true, 'kind' => 'object', 'fields' => stringFields(['@type', 'thumbnailUrl'])], '@param  array<string, mixed>  $poster'],
    'a key with a dot' => [['name' => 'poster', 'required' => true, 'kind' => 'object', 'fields' => stringFields(['og.title'])], '@param  array<string, mixed>  $poster'],
    'a key that starts with @ in list items' => [['name' => 'posters', 'required' => true, 'kind' => 'array', 'items' => ['kind' => 'object', 'fields' => stringFields(['@type', 'thumbnailUrl'])]], '@param  list<array<string, mixed>>  $posters'],
]);
