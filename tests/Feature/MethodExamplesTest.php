<?php

declare(strict_types=1);

use Lakeview\Sdk\Lakeview;

it('shows a call to every public resource method', function (): void {
    $examples = (string) file_get_contents(dirname(__DIR__, 2).'/docs/methods.md');
    $missing = [];

    foreach ((new ReflectionClass(Lakeview::class))->getMethods(ReflectionMethod::IS_PUBLIC) as $entry) {
        $resource = (string) $entry->getReturnType();

        if (! str_starts_with($resource, 'Lakeview\\Sdk\\Resources\\')) {
            continue;
        }

        foreach ((new ReflectionClass($resource))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            $call = "{$entry->getName()}()->{$method->getName()}(";

            if (! $method->isConstructor() && ! str_contains($examples, $call)) {
                $missing[] = $call;
            }
        }
    }

    expect($missing)->toBe([], 'docs/methods.md ships with the package. Add an example for each call it does not show.');
});
