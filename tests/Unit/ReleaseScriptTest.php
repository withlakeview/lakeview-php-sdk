<?php

declare(strict_types=1);

// Runs scripts/release.sh in a scratch checkout of main whose origin is a local bare repo.
// npm, gh, the signoff script and release-please are stand-ins that write the arguments they
// were started with to `calls`, and a line more when their environment holds the release token.

const RELEASE_TOKEN = 'github_pat_example';

/** @return array{int, string} The exit code and what the command wrote. */
function runInFolder(string $directory, string $command, array $env = []): array
{
    $process = proc_open(
        $command.' 2>&1',
        [['file', '/dev/null', 'r'], ['pipe', 'w']],
        $pipes,
        $directory,
        [...array_filter(getenv(), fn (string $name): bool => ! str_starts_with($name, 'GIT_'), ARRAY_FILTER_USE_KEY), ...$env],
    );
    $output = stream_get_contents($pipes[1]);

    return [proc_close($process), (string) $output];
}

function releaseStandIn(string $path, string $body = ''): void
{
    @mkdir(dirname($path), recursive: true);
    file_put_contents($path, <<<'SH'
        #!/bin/sh
        echo "$(basename "$0") $*" >> calls
        [ -z "${RELEASE_PLEASE_TOKEN:-}" ] || echo "$(basename "$0") has the token" >> calls

        SH.$body);
    chmod($path, 0755);
}

/** @return array{int, string, string} The exit code, the output and the stand-ins' calls. */
function runReleaseScript(string $repo, string $token, string $arguments = ''): array
{
    [$status, $output] = runInFolder(
        $repo,
        'bash '.escapeshellarg(dirname(__DIR__, 2).'/scripts/release.sh').' '.$arguments,
        ['RELEASE_PLEASE_TOKEN' => $token, 'PATH' => "{$repo}/bin:".getenv('PATH')],
    );

    return [$status, $output, is_file("{$repo}/calls") ? (string) file_get_contents("{$repo}/calls") : ''];
}

beforeEach(function (): void {
    $this->repo = sys_get_temp_dir().'/release-'.bin2hex(random_bytes(6));
    mkdir($this->repo);
    file_put_contents("{$this->repo}/.gitignore", "bin/\ncalls\ntoken-read\nnode_modules/\n");
    releaseStandIn("{$this->repo}/scripts/release-signoff.sh");
    runInFolder($this->repo, 'git init -q -b main && git add . && git -c user.name=test -c user.email=test@example.test commit -q -m first');
    releaseStandIn("{$this->repo}/bin/npm");
    releaseStandIn("{$this->repo}/bin/gh", "echo withlakeview/example\n");
    // Copies what it reads from the --token path, as release-please reads it.
    releaseStandIn(
        "{$this->repo}/scripts/release-tool/node_modules/.bin/release-please",
        'while [ $# -gt 1 ]; do [ "$1" != --token ] || cat "$2" > token-read; shift; done'."\n",
    );
    runInFolder($this->repo, 'git clone -q --bare . bin/origin.git && git remote add origin bin/origin.git');
});

afterEach(function (): void {
    runInFolder(sys_get_temp_dir(), 'rm -rf '.escapeshellarg($this->repo));
});

it('stops before anything runs without a token for this repository alone', function (string $token, string $message): void {
    [$status, $output, $calls] = runReleaseScript($this->repo, $token);

    expect($status)->not->toBe(0)
        ->and($output)->toContain($message)
        ->and($calls)->toBe('');
})->with([
    'no token' => ['', 'RELEASE_PLEASE_TOKEN is not set'],
    'a gh login token' => ['gho_example', 'not a fine-grained token'],
    'a classic token' => ['ghp_example', 'not a fine-grained token'],
]);

it('gives release-please the token through a file and keeps it out of every command line', function (): void {
    [$status, $output, $calls] = runReleaseScript($this->repo, RELEASE_TOKEN, '-n');

    expect($status)->toBe(0, $output)
        ->and(trim((string) file_get_contents("{$this->repo}/token-read")))->toBe(RELEASE_TOKEN)
        ->and($calls)->toMatch('{^release-please github-release --token /dev/fd/\d+ .* --dry-run$}m')
        ->and($calls)->toMatch('{^release-please release-pr --token /dev/fd/\d+ .* --dry-run$}m')
        ->and($calls)->toContain('release-signoff.sh -n')
        ->and($calls)->not->toContain(RELEASE_TOKEN)
        ->and($calls)->not->toContain('has the token')
        ->and($calls)->not->toContain('gh auth token');
});

it('installs release-please from its lockfile without running install scripts', function (): void {
    [, , $calls] = runReleaseScript($this->repo, RELEASE_TOKEN, '-n');
    $root = dirname(__DIR__, 2).'/scripts/release-tool';
    $version = json_decode((string) file_get_contents("{$root}/package.json"), true)['dependencies']['release-please'];
    $locked = json_decode((string) file_get_contents("{$root}/package-lock.json"), true)['packages'];

    expect($calls)->toMatch('{^npm ci --prefix scripts/release-tool --ignore-scripts}m')
        ->and($version)->toMatch('/^\d+\.\d+\.\d+$/')
        ->and($locked['node_modules/release-please']['version'])->toBe($version)
        ->and(array_filter($locked, fn (array $package, string $path): bool => $path !== '' && ! isset($package['integrity']), ARRAY_FILTER_USE_BOTH))->toBe([]);
});
