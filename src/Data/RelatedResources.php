<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Data;

/**
 * The resources a resource's relationships name, looked up in the answer's `included`.
 *
 * @internal
 */
final readonly class RelatedResources
{
    /** @var array<string, mixed> */
    private array $relationships;

    /** @var array<string, array<string, mixed>> */
    private array $included;

    /**
     * @param  array<string, mixed>  $resource
     * @param  array<int, array<string, mixed>>  $included
     */
    public function __construct(array $resource, array $included)
    {
        $this->relationships = (array) ($resource['relationships'] ?? []);
        $index = [];
        foreach ($included as $entry) {
            $index[self::key($entry)] = $entry;
        }
        $this->included = $index;
    }

    /**
     * Every resource the relationship names that `included` carries; null when the
     * resource does not say what the relationship holds.
     *
     * @template T
     *
     * @param  callable(array<string, mixed>): T  $reader
     * @return ?list<T>
     */
    public function many(string $name, callable $reader): ?array
    {
        $links = $this->relationships[$name]['data'] ?? null;
        if (! is_array($links)) {
            return null;
        }
        $found = [];
        foreach ($links as $link) {
            $resource = $this->included[self::key((array) $link)] ?? null;
            if ($resource !== null) {
                $found[] = $reader($resource);
            }
        }

        return $found;
    }

    /**
     * The one resource the relationship names; null when it names none or `included`
     * does not carry it.
     *
     * @template T
     *
     * @param  callable(array<string, mixed>): T  $reader
     * @return ?T
     */
    public function one(string $name, callable $reader): mixed
    {
        $link = $this->relationships[$name]['data'] ?? null;
        $resource = is_array($link) ? $this->included[self::key($link)] ?? null : null;

        return $resource === null ? null : $reader($resource);
    }

    /** @param  array<array-key, mixed>  $resource */
    private static function key(array $resource): string
    {
        return ($resource['type'] ?? '')."\n".($resource['id'] ?? '');
    }
}
