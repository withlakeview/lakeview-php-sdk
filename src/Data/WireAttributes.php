<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Data;

use Lakeview\Sdk\LakeviewException;

/**
 * Reads one JSON object from the wire. A nullable read gives null when the key is
 * absent or null, and casts any other value. Other reads cast null to the type's empty value.
 *
 * @internal
 */
final readonly class WireAttributes
{
    /**
     * @param  array<array-key, mixed>  $values
     * @param  array<array-key, mixed>  $resource
     */
    public function __construct(private array $values, private array $resource = []) {}

    /**
     * Reads the `attributes` of a JSON:API resource.
     *
     * @param  array<array-key, mixed>  $resource
     */
    public static function ofResource(array $resource): self
    {
        return new self((array) ($resource['attributes'] ?? []), $resource);
    }

    /**
     * The id of the resource given to `ofResource()`.
     *
     * @throws LakeviewException
     */
    public function id(): string
    {
        return (string) ($this->resource['id'] ?? throw LakeviewException::missingField('id'));
    }

    public function raw(string $key): mixed
    {
        return $this->values[$key] ?? null;
    }

    public function string(string $key): string
    {
        return (string) $this->raw($key);
    }

    public function int(string $key): int
    {
        return (int) $this->raw($key);
    }

    public function float(string $key): float
    {
        return (float) $this->raw($key);
    }

    public function bool(string $key): bool
    {
        return (bool) $this->raw($key);
    }

    public function nullableString(string $key): ?string
    {
        return isset($this->values[$key]) ? (string) $this->values[$key] : null;
    }

    public function nullableInt(string $key): ?int
    {
        return isset($this->values[$key]) ? (int) $this->values[$key] : null;
    }

    public function nullableFloat(string $key): ?float
    {
        return isset($this->values[$key]) ? (float) $this->values[$key] : null;
    }

    public function nullableBool(string $key): ?bool
    {
        return isset($this->values[$key]) ? (bool) $this->values[$key] : null;
    }

    /**
     * The value only when the wire sent a string. Nothing is cast, so a number in
     * an error body reads as null, not as its digits.
     */
    public function stringOrNull(string $key): ?string
    {
        $value = $this->values[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function array(string $key): array
    {
        return (array) $this->raw($key);
    }

    /**
     * Null unless the wire sent an array.
     *
     * @return array<array-key, mixed>|null
     */
    public function nullableArray(string $key): ?array
    {
        $value = $this->values[$key] ?? null;

        return is_array($value) ? $value : null;
    }

    /**
     * A nested object handed to a DTO's reader, or null unless the wire sent an array.
     *
     * @template T
     *
     * @param  callable(array<array-key, mixed>): T  $reader
     * @return T|null
     */
    public function nullableInto(string $key, callable $reader): mixed
    {
        $value = $this->nullableArray($key);

        return $value === null ? null : $reader($value);
    }

    /**
     * @return list<string>
     */
    public function stringList(string $key): array
    {
        return array_values(array_map(strval(...), $this->array($key)));
    }

    /**
     * Each object of a list handed to a Data class's reader.
     *
     * @template T
     *
     * @param  callable(array<array-key, mixed>): T  $reader
     * @return list<T>
     */
    public function list(string $key, callable $reader): array
    {
        // A loop, not array_map(): a stack trace records the arguments of array_map(), which
        // would be the whole list with its credentials.
        $read = [];
        foreach ($this->array($key) as $item) {
            $read[] = $reader($item);
        }

        return $read;
    }

    /**
     * @template T
     *
     * @param  callable(array<array-key, mixed>): T  $reader
     * @return list<T>|null
     */
    public function nullableList(string $key, callable $reader): ?array
    {
        return $this->nullableArray($key) === null ? null : $this->list($key, $reader);
    }

    /**
     * The nested object at the key, or an empty one when the wire sent no array.
     */
    public function object(string $key): self
    {
        return new self($this->nullableArray($key) ?? []);
    }
}
