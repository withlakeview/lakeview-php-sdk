#!/usr/bin/env bash
#
# Run the checks of lakeview/laravel-sdk against the code in this checkout.
# Usage: scripts/check-laravel-package.sh
#
# An app that installs the Laravel package gets this one with it, and a release
# of this one reaches that app with `composer update`. So run this before a
# release (AGENTS.md says how to release), and release nothing when it fails.
#
# The Laravel package comes from its main branch on GitHub. To use a checkout,
# name it in LAKEVIEW_LARAVEL_SDK_DIR. A breaking release needs that: the
# Laravel package refuses the version until its composer.json accepts it, and
# that change cannot merge there before the version is on Packagist.
#
# Only files that git tracks are used, here and there.
set -euo pipefail

cd "$(git rev-parse --show-toplevel)"
die() { echo "check-laravel-package: $*" >&2; exit 1; }

# The version this code will get, by the rules in release-please-config.json.
released="$(sed -nE 's/.*"\.": *"([0-9]+\.[0-9]+\.[0-9]+)".*/\1/p' .release-please-manifest.json)"
[ -n "$released" ] || die ".release-please-manifest.json has no version."
version="$released"
# Without a tag for that version, its Release PR has merged and it is the one to come.
if git rev-parse -q --verify "refs/tags/v$released" >/dev/null; then
  IFS=. read -r major minor patch <<<"$released"
  messages="$(git log --format=%B "v$released..HEAD")"
  if ! grep -qE '^([a-z]+(\([^)]*\))?!: |BREAKING[ -]CHANGE: )' <<<"$messages"; then
    version="$major.$minor.$((patch + 1))"
  elif [ "$major" = 0 ]; then
    version="0.$((minor + 1)).0"
  else
    version="$((major + 1)).0.0"
  fi
fi

work="$(mktemp -d "${TMPDIR:-/tmp}/check-laravel.XXXXXX")"
trap 'rm -rf "$work"' EXIT

laravel="${LAKEVIEW_LARAVEL_SDK_DIR:-}"
if [ -z "$laravel" ]; then
  laravel="$work/laravel"
  owner="$(gh repo view --json owner --jq .owner.login)"
  gh repo clone "$owner/lakeview-laravel-sdk" "$laravel" -- --quiet --depth 1 ||
    die "could not get the Laravel package from GitHub."
fi
[ -f "$laravel/scripts/q-all-php.sh" ] || die "$laravel is not a checkout of the Laravel package."

echo "check-laravel-package: checking the Laravel package with this code as version $version"
export LAKEVIEW_PHP_SDK_DIR="$PWD" LAKEVIEW_PHP_SDK_VERSION="$version"

# The newest packages the Laravel package allows, and the oldest, at the same time.
(cd "$laravel" && bash scripts/q-all-php.sh 8.5) >"$work/newest.log" 2>&1 &
newest=$!
(cd "$laravel" && bash scripts/q-all-php.sh 8.3 lowest) >"$work/oldest.log" 2>&1 &
oldest=$!

failed=0
wait "$newest" || { failed=1; echo "check-laravel-package: failed on PHP 8.5 with the newest packages:" >&2; tail -n 60 "$work/newest.log" >&2; }
wait "$oldest" || { failed=1; echo "check-laravel-package: failed on PHP 8.3 with the oldest packages:" >&2; tail -n 60 "$work/oldest.log" >&2; }
[ "$failed" = 0 ] || die "the Laravel package does not work with this code as version $version."
echo "check-laravel-package: passed"
