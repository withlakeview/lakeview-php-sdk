#!/usr/bin/env bash
#
# Release from this machine. Run it from a clean checkout of main after merging
# to main; it is safe to run again.
# Usage: scripts/release.sh [-n]   (-n: release-please --dry-run, nothing changed)
#
# First scripts/check-laravel-package.sh runs the checks of lakeview/laravel-sdk
# against this code. Nothing is released when they fail. For a breaking release,
# name a checkout of that package that accepts the next version in
# LAKEVIEW_LARAVEL_SDK_DIR. Then:
#
#   1. release-please github-release: when a Release PR has merged, cut its git
#      tag and GitHub release.
#   2. release-please release-pr: open or update the one Release PR with the
#      next version and changelog from the conventional commits since the last
#      release.
#   3. Once "CI Gate" has passed on that PR, it is squash-merged and step 1 runs
#      again to tag it.
#
# release-please runs with its own GitHub token, RELEASE_PLEASE_TOKEN: a fine-grained
# token that can reach this repository and no other. scripts/release-tool/README.md
# says how to create it. The gh commands here use your gh login.
set -euo pipefail

here="$(cd "$(dirname "$0")" && pwd)"
cd "$(git rev-parse --show-toplevel)"
die() { echo "release: $*" >&2; exit 1; }

dry=()
[ "${1:-}" != -n ] || dry=(--dry-run)
branch=release-please--branches--main

git fetch -q origin main --tags
[ -z "$(git status --porcelain)" ] || die "the tree is dirty; release from a clean checkout of main."
[ "$(git rev-parse HEAD)" = "$(git rev-parse origin/main)" ] || die "HEAD is not origin/main; check out origin/main first."

# Unset here, so every other command this script starts runs without the token.
rp_token="${RELEASE_PLEASE_TOKEN:-}"
unset RELEASE_PLEASE_TOKEN
case "$rp_token" in
  github_pat_*) ;;
  '') die "RELEASE_PLEASE_TOKEN is not set. Create the fine-grained token for this repository (scripts/release-tool/README.md) and pass it in that variable." ;;
  *) die "RELEASE_PLEASE_TOKEN is not a fine-grained token (github_pat_...). A gh login token or a classic token reaches every repository; see scripts/release-tool/README.md." ;;
esac

bash "$here/check-laravel-package.sh" || die "the Laravel package's checks did not pass; nothing was released."

# scripts/release-tool/package-lock.json names release-please and every package it
# needs by content hash, so a changed package fails the install. No package's
# install script runs.
tool=scripts/release-tool
npm ci --prefix "$tool" --ignore-scripts --no-audit --no-fund --silent ||
  die "could not install release-please from $tool/package-lock.json; nothing was released."

repo="$(gh repo view --json nameWithOwner --jq .nameWithOwner)"
# release-please reads a --token value that is a path as a file. The token goes in
# through a pipe, so `ps` shows /dev/fd/<n> and never the token.
rp() {
  "$tool/node_modules/.bin/release-please" "$@" --token <(printf '%s\n' "$rp_token") --repo-url "$repo" \
    --config-file release-please-config.json --manifest-file .release-please-manifest.json "${dry[@]}"
}

rp github-release
rp release-pr
[ "${#dry[@]}" = 0 ] || exit 0

num="$(gh pr list -R "$repo" --head "$branch" --state open --json number --jq '.[0].number // empty')"
if [ -n "$num" ]; then
  echo "release: waiting for CI Gate on the Release PR #$num"
  bucket=""
  for _ in $(seq 60); do
    bucket="$(gh pr checks "$num" -R "$repo" --json name,bucket --jq '.[] | select(.name == "CI Gate") | .bucket' 2>/dev/null || true)"
    case "$bucket" in pass | fail | cancel) break ;; esac
    sleep "${RELEASE_WAIT:-15}"
  done
  [ "$bucket" = pass ] || die "CI Gate on PR #$num is '${bucket:-missing}', not passed; nothing was merged. Run this again once it has."
  gh pr merge "$num" -R "$repo" --squash
  rp github-release
  echo "release: merged the Release PR and tagged $(gh release view -R "$repo" --json tagName --jq .tagName)"
fi
