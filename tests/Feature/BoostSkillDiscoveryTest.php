<?php

declare(strict_types=1);

use Lakeview\Sdk\Lakeview;

/**
 * Boost needs a non-empty `name` and `description` in the frontmatter to load
 * a skill from a vendor package.
 */
$skillPath = dirname(__DIR__, 2).'/resources/boost/skills/lakeview-sdk/SKILL.md';

it('ships the Boost skill file at the expected discovery path with valid frontmatter and non-empty name/description', function () use ($skillPath): void {
    expect(file_exists($skillPath))->toBeTrue(
        "SKILL.md not found at {$skillPath}. Boost cannot discover the skill without it."
    );

    $contents = (string) file_get_contents($skillPath);

    expect($contents)->toStartWith('---')
        ->and($contents)->toContain("\n---\n");

    $frontmatter = boostSkillParseFrontmatter($contents);

    expect($frontmatter)->toHaveKey('name')
        ->and($frontmatter['name'])->not->toBeEmpty()
        ->and($frontmatter)->toHaveKey('description')
        ->and($frontmatter['description'])->not->toBeEmpty();
});

it('carries a substantive body that teaches the SDK surface', function () use ($skillPath): void {
    $contents = (string) file_get_contents($skillPath);

    // Guards against accidental truncation or a frontmatter-only file.
    expect(strlen($contents))->toBeGreaterThan(2000)
        ->and($contents)->toContain('multipartUpload()->start(')
        ->and($contents)->toContain('LakeviewException')
        ->and($contents)->toContain('lakeview.webhook');
});

it('shows a call to every public resource method', function () use ($skillPath): void {
    $skill = (string) file_get_contents($skillPath);
    $missing = [];

    foreach ((new ReflectionClass(Lakeview::class))->getMethods(ReflectionMethod::IS_PUBLIC) as $entry) {
        $resource = (string) $entry->getReturnType();

        if (! str_starts_with($resource, 'Lakeview\\Sdk\\Resources\\')) {
            continue;
        }

        foreach ((new ReflectionClass($resource))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            $call = "{$entry->getName()}()->{$method->getName()}(";

            if (! $method->isConstructor() && ! str_contains($skill, $call)) {
                $missing[] = $call;
            }
        }
    }

    expect($missing)->toBe([], 'SKILL.md ships to consumers. Add an example for each call it does not show.');
});

/**
 * Parses only flat bare or single-quoted values, so the test does not depend
 * on a full YAML parser.
 *
 * @return array<string, string>
 */
function boostSkillParseFrontmatter(string $contents): array
{
    $pattern = '/\A---\r?\n(.*?)\r?\n---\r?\n/s';

    if (preg_match($pattern, $contents, $matches) !== 1) {
        return [];
    }

    $fields = [];

    foreach (explode("\n", trim($matches[1])) as $line) {
        if (! str_contains($line, ':')) {
            continue;
        }

        [$key, $rest] = explode(':', $line, 2);
        $value = trim($rest);

        if (str_starts_with($value, "'") && str_ends_with($value, "'")) {
            $value = substr($value, 1, -1);
        }

        $fields[trim($key)] = $value;
    }

    return $fields;
}
