<?php

declare(strict_types=1);

use PhpParser\Error;
use PhpParser\ParserFactory;

/**
 * A reader pastes these snippets. One that does not parse, or calls a method the SDK
 * does not have, fails them on their first try.
 *
 * @return list<string>
 */
function readmePhpSnippets(): array
{
    preg_match_all('/```php\n(.*?)```/s', (string) file_get_contents(dirname(__DIR__, 2).'/README.md'), $matches);

    return $matches[1];
}

it('has only PHP snippets that parse in the README', function (): void {
    $parser = (new ParserFactory())->createForHostVersion();
    $broken = [];

    foreach (readmePhpSnippets() as $snippet) {
        try {
            $parser->parse(str_starts_with($snippet, '<?php') ? $snippet : "<?php\n".$snippet);
        } catch (Error $error) {
            $broken[] = $error->getMessage()."\n".$snippet;
        }
    }

    expect(readmePhpSnippets())->not->toBeEmpty()
        ->and($broken)->toBe([]);
});

it('calls only methods the SDK has in the README', function (): void {
    $lakeview = new Lakeview\Sdk\Lakeview('https://api.example.test/api/v1', 'test-token');

    preg_match_all('/\$lakeview->(\w+)\(\)->(\w+)\(/', implode("\n", readmePhpSnippets()), $calls, PREG_SET_ORDER);
    $missing = [];

    foreach ($calls as [$call, $resource, $method]) {
        if (! method_exists($lakeview, $resource) || ! method_exists($lakeview->{$resource}(), $method)) {
            $missing[] = $call;
        }
    }

    expect($calls)->not->toBeEmpty()
        ->and($missing)->toBe([]);
});
