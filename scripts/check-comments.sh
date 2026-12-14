#!/usr/bin/env bash
# Fails when a comment line carries an issue or pull request number, or a history word.
# The rule is .ai/rules/comments.md. Every Lakeview repo that runs this check uses the same regex.
# The resource traits under src/Resources/Generated are left out: their doc comments are the
# API spec's own descriptions.
# Usage: scripts/check-comments.sh <path>... (paths from the repo root)
set -euo pipefail
cd "$(dirname "$0")/.."
[ $# -gt 0 ] || { echo "usage: scripts/check-comments.sh <path>..." >&2; exit 2; }

comment='(^\s*(//|#(?!\[)|/\*|\*)|\s//\s)'
refs='#[0-9]{2,}\b|\bissue [0-9]+|\bPR [0-9]+|\bticket\b'
history='\b(previously|we changed|was changed|now (we|uses|lives in)|for now|no longer|legacy|old (code|way)|anymore|used to (be|do|call))\b'

status=0
rg -n -P -i --glob '!node_modules' --glob '!vendor' --glob '!src/Resources/Generated/**' -e "$comment.*($refs|$history)" "$@" || status=$?
# rg exits 1 when nothing matches, and 2 on an error such as a missing path.
case "$status" in
  1) exit 0 ;;
  0) echo "check-comments: the comments above carry a ticket reference or history. Say why, not what changed." >&2; exit 1 ;;
  *) exit "$status" ;;
esac
