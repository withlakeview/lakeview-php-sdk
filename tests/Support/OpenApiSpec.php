<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Tests\Support;

use PHPUnit\Framework\Assert;
use RuntimeException;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Saloon\Laravel\Facades\Saloon;

/**
 * The API spec as the tests read it: `openapi/v1.json` itself, the hub's reading of it in
 * `api.json`, and an example of the answer the spec gives each operation.
 */
final class OpenApiSpec
{
    /** The value of every field the spec marks as a credential, in the answers made here. */
    public const string CREDENTIAL = 'a-credential';

    /** @var array<string, mixed>|null */
    private static ?array $spec = null;

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $operations = null;

    /**
     * @return array<string, mixed>
     */
    public static function spec(): array
    {
        return self::$spec ??= self::read('openapi/v1.json');
    }

    /**
     * Walks the spec segment by segment so a moved schema names the missing
     * key instead of failing later on a null.
     *
     * @param  list<string>  $path
     * @return array<string, mixed>
     */
    public static function node(array $path): array
    {
        $node = self::spec();

        foreach ($path as $key) {
            Assert::assertIsArray($node, "Expected an object at spec segment `{$key}`.");
            Assert::assertArrayHasKey(
                $key,
                $node,
                "openapi/v1.json has no `{$key}` on ".implode(' -> ', $path).'; the spec shape moved.'
            );
            $node = $node[$key];
        }

        Assert::assertIsArray($node, 'Expected an object at '.implode(' -> ', $path).'.');

        /** @var array<string, mixed> $node */
        return $node;
    }

    /**
     * The operations of api.json by their id.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function operations(): array
    {
        return self::$operations ??= array_column(self::read('api.json')['operations'], null, 'operation_id');
    }

    /**
     * The schemas of api.json by their name.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function schemas(): array
    {
        return array_column(self::read('api.json')['schemas'], null, 'name');
    }

    /**
     * An answer the spec allows for an operation, with every property present, so a read
     * of it exercises every field: the status and the body, null for an answer without one.
     * A dry run has its own answer, the cost estimate.
     *
     * @return array{int, array<string, mixed>|null}
     */
    public static function answer(string $operationId, bool $dryRun = false): array
    {
        $operation = self::operations()[$operationId];
        $responses = self::spec()['paths']['/v1'.$operation['path']][strtolower((string) $operation['http_method'])]['responses'];

        $wanted = $operation[$dryRun ? 'dry_run_answer' : 'answer']['status'] ?? null;

        foreach ($responses as $status => $response) {
            if ($wanted === null ? ! str_starts_with((string) $status, '2') : (string) $status !== $wanted) {
                continue;
            }

            $schema = self::fullest(array_values($response['content'] ?? [])[0]['schema'] ?? null);
            $body = self::valueFor($schema);
            if (is_array($body) && array_key_exists('next_cursor', $body['meta'] ?? [])) {
                $body['meta']['next_cursor'] = null;
            }

            return [(int) $status, $body];
        }

        throw new RuntimeException("The spec has no answer for {$operationId}.");
    }

    /**
     * Makes every request get the spec's answer for its operation, whichever it is.
     */
    public static function fake(): MockClient
    {
        return Saloon::fake(['*' => function (PendingRequest $pending): MockResponse {
            $path = (string) preg_replace('#^.*?/api/v1#', '', (string) parse_url($pending->getUrl(), PHP_URL_PATH));
            [$status, $body] = self::answer(
                self::operationAt($pending->getMethod()->value, $path),
                $pending->headers()->get('Prefer') === 'dry-run',
            );

            return MockResponse::make($body ?? '', $status);
        }]);
    }

    /**
     * The id of the operation a method and a path with real ids belong to. A path that
     * fits two operations is the one with fewer parameters: `/videos/tags` is not a Video.
     */
    public static function operationAt(string $method, string $path): string
    {
        $found = null;
        foreach (self::operations() as $id => $operation) {
            $pattern = '#^'.preg_replace('/\\\\\{\w+\\\\\}/', '[^/]+', preg_quote((string) $operation['path'], '#')).'$#';
            if ($operation['http_method'] === $method && preg_match($pattern, $path) === 1
                && ($found === null || count($operation['path_params']) < count(self::operations()[$found]['path_params']))) {
                $found = $id;
            }
        }

        return $found ?? throw new RuntimeException("The spec has no operation for {$method} {$path}.");
    }

    /**
     * Of an answer that comes in several forms, the one with the most keys, so its `meta` is read too.
     *
     * @param  array<string, mixed>|null  $schema
     * @return array<string, mixed>|null
     */
    private static function fullest(?array $schema): ?array
    {
        if (! isset($schema['anyOf'])) {
            return $schema;
        }

        $forms = $schema['anyOf'];
        usort($forms, fn (array $a, array $b): int => count($b['properties'] ?? []) <=> count($a['properties'] ?? []));

        return $forms[0];
    }

    /**
     * A value that fits a schema, with every property present.
     *
     * @param  array<string, mixed>|null  $schema
     */
    private static function valueFor(?array $schema): mixed
    {
        if ($schema === null) {
            return null;
        }
        if (isset($schema['$ref'])) {
            return self::valueFor(self::spec()['components']['schemas'][basename((string) $schema['$ref'])]);
        }
        if (isset($schema['anyOf'])) {
            return self::valueFor($schema['anyOf'][0]);
        }
        if (array_key_exists('const', $schema)) {
            return $schema['const'];
        }
        if (isset($schema['enum'])) {
            return array_values(array_filter($schema['enum'], fn (mixed $value): bool => $value !== null))[0] ?? null;
        }

        $type = array_values(array_diff((array) ($schema['type'] ?? []), ['null']))[0] ?? null;

        // An object or a list the spec does not spell out takes the spec's own example.
        $open = fn (array $schema): bool => ! isset($schema['properties']) && ! isset($schema['$ref']) && ! isset($schema['anyOf']);
        if (isset($schema['examples'][0]) && ($type === 'object' && $open($schema) || $type === 'array' && $open($schema['items'] ?? []) && ($schema['items']['type'] ?? 'object') === 'object')) {
            return $schema['examples'][0];
        }

        return match ($type) {
            'string' => match (true) {
                // The spec's two marks of a credential: the format, and an example with a signature in it.
                ($schema['format'] ?? null) === 'password', str_contains((string) json_encode($schema['examples'] ?? []), 'X-Amz-Signature') => self::CREDENTIAL,
                ($schema['format'] ?? null) === 'date-time' => '2026-01-01T00:00:00Z',
                ($schema['format'] ?? null) === 'date' => '2026-01-01',
                default => 'text',
            },
            'integer', 'number' => 1,
            'boolean' => true,
            'array' => ($schema['items'] ?? []) === [] ? [] : [self::valueFor($schema['items'])],
            'object' => array_map(self::valueFor(...), $schema['properties'] ?? []),
            default => null,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private static function read(string $file): array
    {
        return json_decode((string) file_get_contents(dirname(__DIR__, 2).'/'.$file), true, flags: JSON_THROW_ON_ERROR);
    }
}
