<?php

declare(strict_types=1);

use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;

/*
| A method over 50 lines does more than one thing, and a reader cannot hold it in
| one view. Pull a named step out of it.
*/

const METHOD_LINE_LIMIT = 50;

it('keeps every method in src/ at or under 50 lines', function (): void {
    $parser = (new ParserFactory())->createForHostVersion();
    $finder = new NodeFinder;

    $long = [];
    foreach (sourceFiles() as $path) {
        $ast = $parser->parse((string) file_get_contents(dirname(__DIR__, 2).'/'.$path)) ?? [];
        foreach ($finder->findInstanceOf($ast, ClassMethod::class) as $method) {
            if ($method->getEndLine() - $method->getStartLine() + 1 > METHOD_LINE_LIMIT) {
                $long[] = "{$path}::{$method->name->toString()}";
            }
        }
    }

    expect($long)->toBe([], 'Split these methods: they are over '.METHOD_LINE_LIMIT.' lines.');
});
