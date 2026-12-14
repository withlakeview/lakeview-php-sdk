<?php

declare(strict_types=1);

/*
| A Data class reads the wire through WireAttributes, and a request reads its answer
| through one() or many(). Each wire rule is then written once, and a hand-typed
| copy cannot drift from it.
*/

it('reads the wire through the shared readers', function (string $directory, string $pattern, string $instead): void {
    $offenders = array_values(array_filter(
        sourceFiles($directory),
        static fn (string $path): bool => str_contains((string) file_get_contents(dirname(__DIR__, 2).'/'.$path), $pattern),
    ));

    expect($offenders)->toBe([], "Use {$instead} instead of `{$pattern}`.");
})->with([
    'attribute casts' => ['src/Data', 'isset($attrs[', 'WireAttributes'],
    'the answer of a request' => ['src/Requests', '$response->json(', 'ApiRequest::one() or many()'],
]);
