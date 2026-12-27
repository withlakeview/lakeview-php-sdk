#!/usr/bin/env bash
#
# Check the SDK on one PHP version, with dependencies resolved afresh.
# Usage: scripts/q-all-php.sh <8.3|8.4|8.5> [lowest]
#
# composer.lock is not committed, so a consumer resolves the dependencies
# afresh. The checkout's vendor/ may be stale or resolved on another PHP, so
# this copies the tracked files into a throwaway directory and runs
# `composer update` there. `lowest` takes the oldest version of each package
# that composer.json allows, which on PHP 8.3 means Laravel 12.
#
# PHP 8.5 with the newest packages runs all of `composer q`. Every other run is
# the tests alone, because the code style and PHPStan answer the same on each.
#
# The binary comes from Herd (php83, php84, php85), or from PHP_83, PHP_84 or
# PHP_85 when set. A missing binary, or one that reports another version, fails
# rather than being skipped.
set -euo pipefail

version="${1:-}"
packages="${2:-newest}"
case "$version" in 8.3 | 8.4 | 8.5) ;; *) echo "usage: q-all-php.sh <8.3|8.4|8.5> [lowest]" >&2; exit 2 ;; esac
case "$packages" in newest | lowest) ;; *) echo "usage: q-all-php.sh <8.3|8.4|8.5> [lowest]" >&2; exit 2 ;; esac

short="${version/./}"
override="PHP_$short"
php="${!override:-$HOME/Library/Application Support/Herd/bin/php$short}"
root="$(git rev-parse --show-toplevel)"
composer="$(command -v composer)" || { echo "q-all-php: composer is not on PATH" >&2; exit 1; }

if [ ! -x "$php" ]; then
  echo "q-all-php: no PHP $version binary at $php; set $override" >&2
  exit 1
fi
actual="$("$php" -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
if [ "$actual" != "$version" ]; then
  echo "q-all-php: $php is PHP $actual, not $version" >&2
  exit 1
fi

work="$(mktemp -d "${TMPDIR:-/tmp}/sdk-q.XXXXXX")"
trap 'rm -rf "$work"' EXIT

(cd "$root" && git ls-files -z | xargs -0 tar -cf -) | tar -xf - -C "$work"
cd "$work"

# Composer starts vendor/bin tools through `#!/usr/bin/env php`, so they run
# on whichever php is first on PATH, not the one running Composer. A php link
# to the wanted binary goes first.
mkdir -p "$work/.bin"
ln -s "$php" "$work/.bin/php"
export PATH="$work/.bin:$PATH"

# --no-scripts: the only install script installs the git hooks, which belong
# to the checkout, not this copy.
update=(update --no-interaction --prefer-dist --no-progress --no-scripts)
[ "$packages" = newest ] || update+=(--prefer-lowest)
"$php" "$composer" "${update[@]}"

run=test
[ "$version-$packages" != 8.5-newest ] || run=q
"$php" "$composer" "$run"
echo "q-all-php: composer $run passed on PHP $version with the $packages packages"
