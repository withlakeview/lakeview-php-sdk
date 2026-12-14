<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Concerns;

use Closure;
use Lakeview\Sdk\Exceptions\MissingFieldException;
use Saloon\Http\Response;

/**
 * @internal
 */
trait HydratesDataList
{
    /**
     * Hydrates every item under `data`. Each item gets its resource and the document's
     * `included`, null when the document has none. Most list endpoints send the whole
     * list in one response. A paged list is hydrated one page at a time.
     *
     * @template T of object
     *
     * @param  Closure(array<string, mixed>, ?array<int, array<string, mixed>>): T  $item
     * @return list<T>
     */
    private function listFrom(Response $response, Closure $item): array
    {
        $included = $response->json('included');
        $included = is_array($included) ? $included : null;

        return MissingFieldException::whileReading(
            $response,
            fn (): array => array_map(fn (array $resource): object => $item($resource, $included), array_values((array) $response->json('data', []))),
        );
    }
}
