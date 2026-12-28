<?php

declare(strict_types=1);

// Runs scripts/release.sh in a scratch checkout of main whose origin is a local bare repo.
// npm, gh and release-please are stand-ins that write the arguments they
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
function runReleaseScript(string $repo, string $token, string $arguments = '', array $env = []): array
{
    [$status, $output] = runInFolder(
        $repo,
        'bash '.escapeshellarg(dirname(__DIR__, 2).'/scripts/release.sh').' '.$arguments,
        ['RELEASE_PLEASE_TOKEN' => $token, 'PATH' => "{$repo}/bin:".getenv('PATH'), 'RELEASE_WAIT' => '0', 'LAKEVIEW_LARAVEL_SDK_DIR' => "{$repo}/bin/laravel", ...$env],
    );

    return [$status, $output, is_file("{$repo}/calls") ? (string) file_get_contents("{$repo}/calls") : ''];
}

/** A checkout of the Laravel package whose checks end with this exit code. */
function laravelPackage(string $repo, int $exitCode = 0, string $folder = 'bin/laravel'): void
{
    releaseStandIn("{$repo}/{$folder}/scripts/q-all-php.sh", <<<SH
        echo "laravel checks \$* with \$LAKEVIEW_PHP_SDK_VERSION" >> "\$LAKEVIEW_PHP_SDK_DIR/calls"
        echo "what the Laravel checks wrote"
        exit {$exitCode}

        SH);
}

function commitToMain(string $repo, string $message): void
{
    runInFolder($repo, 'git -c user.name=test -c user.email=test@example.test commit -q --allow-empty -m '.escapeshellarg($message).' && git push -q origin main');
}

beforeEach(function (): void {
    $this->repo = sys_get_temp_dir().'/release-'.bin2hex(random_bytes(6));
    mkdir($this->repo);
    file_put_contents("{$this->repo}/.gitignore", "bin/\ncalls\ngate\ntoken-read\nnode_modules/\n");
    file_put_contents("{$this->repo}/.release-please-manifest.json", '{".": "0.18.3"}');
    runInFolder($this->repo, 'git init -q -b main && git add . && git -c user.name=test -c user.email=test@example.test commit -q -m first && git tag v0.18.3');
    releaseStandIn("{$this->repo}/bin/npm");
    // One open Release PR, whose CI Gate ended as the file `gate` says.
    releaseStandIn("{$this->repo}/bin/gh", <<<'SH'
        case "$1 $2" in
          "pr list") echo 7 ;;
          "pr checks") cat gate ;;
          "pr merge" | "release view") ;;
          "repo view") case "$*" in *owner*) echo withlakeview ;; *) echo withlakeview/example ;; esac ;;
          "repo clone") cp -R bin/on-github "$4" ;;
          *) echo withlakeview/example ;;
        esac

        SH);
    // Copies what it reads from the --token path, as release-please reads it.
    releaseStandIn(
        "{$this->repo}/scripts/release-tool/node_modules/.bin/release-please",
        'while [ $# -gt 1 ]; do [ "$1" != --token ] || cat "$2" > token-read; shift; done'."\n",
    );
    laravelPackage($this->repo);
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

it('merges the Release PR only once its checks passed on GitHub', function (string $gate, bool $merged): void {
    file_put_contents("{$this->repo}/gate", $gate);
    [$status, $output, $calls] = runReleaseScript($this->repo, RELEASE_TOKEN);

    expect($status === 0)->toBe($merged, $output)
        ->and(str_contains($calls, 'gh pr merge 7'))->toBe($merged);
})->with([
    'passed' => ['pass', true],
    'failed' => ['fail', false],
]);

it('releases nothing when the Laravel package fails with this code', function (): void {
    laravelPackage($this->repo, exitCode: 1);
    [$status, $output, $calls] = runReleaseScript($this->repo, RELEASE_TOKEN);

    expect($status)->not->toBe(0)
        ->and($output)->toContain('what the Laravel checks wrote', 'nothing was released')
        ->and($calls)->toContain('laravel checks')
        ->and($calls)->not->toContain('release-please');
});

it('checks the Laravel package with its newest and its oldest packages, without the token', function (): void {
    [$status, $output, $calls] = runReleaseScript($this->repo, RELEASE_TOKEN, '-n');

    expect($status)->toBe(0, $output)
        ->and($calls)->toContain('laravel checks 8.5 with', 'laravel checks 8.3 lowest with')
        ->and($calls)->not->toContain('has the token')
        ->and(strrpos($calls, 'laravel checks'))->toBeLessThan(strpos($calls, 'release-please'));
});

// The Laravel package accepts one line of versions, so it must be tried with the version that comes out.
it('checks the Laravel package with the version that the commits will give', function (array $messages, string $manifest, string $version, bool $tagged = true): void {
    file_put_contents("{$this->repo}/.release-please-manifest.json", '{".": "'.$manifest.'"}');
    runInFolder($this->repo, 'git add .release-please-manifest.json');
    if ($tagged) {
        runInFolder($this->repo, "git tag -f v{$manifest}");
    }
    foreach ($messages as $message) {
        commitToMain($this->repo, $message);
    }
    [$status, $output, $calls] = runReleaseScript($this->repo, RELEASE_TOKEN, '-n');

    expect($status)->toBe(0, $output)
        ->and($calls)->toContain("laravel checks 8.5 with {$version}\n");
})->with([
    'a new call' => [['feat: a call'], '0.18.3', '0.18.4'],
    'a breaking subject' => [['feat!: rename a call', 'fix: a retry'], '0.18.3', '0.19.0'],
    'a breaking subject with a scope' => [['refactor(uploads)!: rename a call'], '0.18.3', '0.19.0'],
    'a breaking footer' => [["fix: a call\n\nBREAKING CHANGE: it has another name"], '0.18.3', '0.19.0'],
    'a breaking change from 1.0 on' => [['feat!: rename a call'], '1.4.2', '2.0.0'],
    'a merged Release PR without its tag' => [['chore(main): release 0.19.0'], '0.19.0', '0.19.0', false],
]);

it('takes the Laravel package from GitHub when no checkout is named', function (): void {
    laravelPackage($this->repo, folder: 'bin/on-github');
    [$status, $output, $calls] = runReleaseScript($this->repo, RELEASE_TOKEN, '-n', ['LAKEVIEW_LARAVEL_SDK_DIR' => '']);

    expect($status)->toBe(0, $output)
        ->and($calls)->toContain('gh repo clone withlakeview/lakeview-laravel-sdk', 'laravel checks 8.5 with 0.18.4');
});
