<?php

declare(strict_types=1);

// Runs scripts/check-laravel-package.sh in a scratch git repo. gh and the Laravel
// package's scripts/q-all-php.sh are stand-ins that write how they were started to `calls`.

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

function standIn(string $path, string $body): void
{
    @mkdir(dirname($path), recursive: true);
    file_put_contents($path, "#!/bin/sh\n".$body);
    chmod($path, 0755);
}

/** @return array{int, string, string} The exit code, the output and the stand-ins' calls. */
function runCheck(string $repo, array $env = []): array
{
    [$status, $output] = runInFolder(
        $repo,
        'bash '.escapeshellarg(dirname(__DIR__, 2).'/scripts/check-laravel-package.sh'),
        ['PATH' => "{$repo}/bin:".getenv('PATH'), 'LAKEVIEW_LARAVEL_SDK_DIR' => "{$repo}/bin/laravel", ...$env],
    );

    return [$status, $output, is_file("{$repo}/calls") ? (string) file_get_contents("{$repo}/calls") : ''];
}

/** A checkout of the Laravel package whose checks end with this exit code. */
function laravelPackage(string $repo, int $exitCode = 0, string $folder = 'bin/laravel'): void
{
    standIn("{$repo}/{$folder}/scripts/q-all-php.sh", <<<SH
        echo "laravel checks \$* with \$LAKEVIEW_PHP_SDK_VERSION" >> "\$LAKEVIEW_PHP_SDK_DIR/calls"
        echo "what the Laravel checks wrote"
        exit {$exitCode}

        SH);
}

function commit(string $repo, string $message): void
{
    runInFolder($repo, 'git -c user.name=test -c user.email=test@example.test commit -q --allow-empty -m '.escapeshellarg($message));
}

beforeEach(function (): void {
    $this->repo = sys_get_temp_dir().'/check-laravel-'.bin2hex(random_bytes(6));
    mkdir($this->repo);
    file_put_contents("{$this->repo}/.gitignore", "bin/\ncalls\n");
    file_put_contents("{$this->repo}/.release-please-manifest.json", '{".": "0.18.3"}');
    runInFolder($this->repo, 'git init -q -b main && git add . && git -c user.name=test -c user.email=test@example.test commit -q -m first && git tag v0.18.3');
    standIn("{$this->repo}/bin/gh", <<<'SH'
        echo "gh $*" >> calls
        case "$1 $2" in
          "repo view") echo withlakeview ;;
          "repo clone") cp -R bin/on-github "$4" ;;
        esac

        SH);
    laravelPackage($this->repo);
});

afterEach(function (): void {
    runInFolder(sys_get_temp_dir(), 'rm -rf '.escapeshellarg($this->repo));
});

it('fails and shows what the Laravel checks wrote when they fail with this code', function (): void {
    laravelPackage($this->repo, exitCode: 1);
    [$status, $output, $calls] = runCheck($this->repo);

    expect($status)->not->toBe(0)
        ->and($output)->toContain('what the Laravel checks wrote', 'does not work with this code')
        ->and($calls)->toContain('laravel checks');
});

it('checks the Laravel package with its newest and its oldest packages', function (): void {
    [$status, $output, $calls] = runCheck($this->repo);

    expect($status)->toBe(0, $output)
        ->and($calls)->toContain('laravel checks 8.5 with', 'laravel checks 8.3 lowest with');
});

// The Laravel package accepts one line of versions, so it must be tried with the version that comes out.
it('checks the Laravel package with the version that the commits will give', function (array $messages, string $manifest, string $version, bool $tagged = true): void {
    file_put_contents("{$this->repo}/.release-please-manifest.json", '{".": "'.$manifest.'"}');
    runInFolder($this->repo, 'git add .release-please-manifest.json');
    if ($tagged) {
        runInFolder($this->repo, "git tag -f v{$manifest}");
    }
    foreach ($messages as $message) {
        commit($this->repo, $message);
    }
    [$status, $output, $calls] = runCheck($this->repo);

    expect($status)->toBe(0, $output)
        ->and($calls)->toContain("laravel checks 8.5 with {$version}\n");
})->with([
    'a new call' => [['feat: a call'], '0.18.3', '0.18.4'],
    'a breaking subject' => [['feat!: rename a call', 'fix: a retry'], '0.18.3', '0.19.0'],
    'a breaking subject with a scope' => [['refactor(uploads)!: rename a call'], '0.18.3', '0.19.0'],
    'a breaking footer' => [["fix: a call\n\nBREAKING CHANGE: it has another name"], '0.18.3', '0.19.0'],
    'a breaking change from 1.0 on' => [['feat!: rename a call'], '1.4.2', '2.0.0'],
    'a merged release PR without its tag' => [['chore(main): release 0.19.0'], '0.19.0', '0.19.0', false],
]);

it('takes the Laravel package from GitHub when no checkout is named', function (): void {
    laravelPackage($this->repo, folder: 'bin/on-github');
    [$status, $output, $calls] = runCheck($this->repo, ['LAKEVIEW_LARAVEL_SDK_DIR' => '']);

    expect($status)->toBe(0, $output)
        ->and($calls)->toContain('gh repo clone withlakeview/lakeview-laravel-sdk', 'laravel checks 8.5 with 0.18.4');
});
