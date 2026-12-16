#!/usr/bin/env bash
#
# Fail when a file the SDK hub shares differs from the hub's copy: openapi/v1.json,
# names.json, api.json, conformance/ and the two gate scripts its sync.sh lists.
# The pre-push gate runs this.
#
# The hub is the one place these files change: it takes the spec from Lakeview,
# and its sync.sh copies them into every Lakeview SDK. The tests here read
# the committed copies, so they cannot see a copy fall behind.
#
# The hub is the `lakeview-sdks` checkout next to this repo's main checkout
# (found through the shared git dir, so it works from any worktree), or
# LAKEVIEW_SDKS_DIR. Without one the check is skipped with a note: a
# contributor who has only this repo can still push, and `composer q` never
# needs the hub.
set -euo pipefail

root="$(git rev-parse --show-toplevel)"
main_checkout="$(dirname "$(git rev-parse --path-format=absolute --git-common-dir)")"
hub="${LAKEVIEW_SDKS_DIR:-$(dirname "$main_checkout")/lakeview-sdks}"
# A git hook exports GIT_DIR for this repo, which would make the hub's script
# read this repo instead of its own.
unset GIT_DIR GIT_WORK_TREE GIT_INDEX_FILE GIT_COMMON_DIR

if [ ! -x "$hub/sync.sh" ]; then
  echo "check-hub: SKIPPED, no hub checkout at $hub. The spec, names, api.json and cases were not compared with the hub."
  exit 0
fi

"$hub/sync.sh" --check "$root" || {
  echo "check-hub: copy the hub's files here with $hub/sync.sh $root, then fix what fails" >&2
  exit 1
}
