<?php

declare(strict_types=1);

it('needs no framework', function (): void {
    $composer = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/composer.json'), true, flags: JSON_THROW_ON_ERROR);

    $offenders = array_values(array_filter(
        sourceFiles(),
        static fn (string $path): bool => preg_match('~\\b(Illuminate|Laravel|Symfony)\\\\~', (string) file_get_contents(dirname(__DIR__, 2).'/'.$path)) === 1,
    ));

    expect($offenders)->toBe([])
        ->and(array_keys($composer['require']))->toBe(['php', 'composer-runtime-api', 'guzzlehttp/guzzle', 'saloonphp/saloon']);
});
