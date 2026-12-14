<?php

declare(strict_types=1);

use Saloon\Enums\Method;

/**
 * A caller who retries a write on its own passes the key it used before, so the server
 * applies the write once. A read has no key to pass.
 */
it('lets the caller set the Idempotency-Key of every write request, and of no read', function (): void {
    $wrong = [];

    foreach (sourceFiles('src/Requests') as $path) {
        $class = 'Lakeview\\Sdk\\'.str_replace('/', '\\', substr($path, strlen('src/'), -strlen('.php')));
        $reflection = new ReflectionClass($class);
        $parameters = array_map(
            static fn (ReflectionParameter $parameter): string => $parameter->getName(),
            $reflection->getConstructor()?->getParameters() ?? [],
        );

        if (in_array('idempotencyKey', $parameters, true) === ($reflection->getDefaultProperties()['method'] === Method::GET)) {
            $wrong[] = $class;
        }
    }

    expect($wrong)->toBe([]);
});
