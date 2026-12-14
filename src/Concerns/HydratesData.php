<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Concerns;

use Closure;
use Lakeview\Sdk\Exceptions\MissingFieldException;
use Saloon\Http\Response;

/**
 * @internal
 */
trait HydratesData
{
    /**
     * Hydrates the one resource under `data`. The item gets the document's `data`,
     * `included` and `meta`, in that order, the last two as null when the document
     * has none. A Data class that takes fewer is passed the same way, because PHP
     * drops the extra arguments.
     *
     * @template T of object
     *
     * @param  Closure(array<string, mixed>, ?array<int, array<string, mixed>>, ?array<string, mixed>): T  $item
     * @return T
     */
    private function oneFrom(Response $response, Closure $item): object
    {
        $included = $response->json('included');
        $meta = $response->json('meta');

        return MissingFieldException::whileReading($response, fn (): object => $item(
            (array) $response->json('data'),
            is_array($included) ? $included : null,
            is_array($meta) ? $meta : null,
        ));
    }

    /**
     * Hydrates an answer that has no `data` around it: the item gets the whole body.
     *
     * @template T of object
     *
     * @param  Closure(array<array-key, mixed>): T  $item
     * @return T
     */
    private function wholeFrom(Response $response, Closure $item): object
    {
        return MissingFieldException::whileReading($response, fn (): object => $item((array) $response->json()));
    }
}
