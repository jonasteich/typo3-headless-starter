#!/usr/bin/env bash
# Stop hook: Claude can only finish when all checks and the browser tests pass. States that passed before are skipped.
cd "${CLAUDE_PROJECT_DIR:-$(dirname "$0")/../..}" || exit 0

.githooks/checks.sh cms frontend e2e
case $? in
    0) exit 0 ;;
    # Say so instead of blocking: only a person can decide to start DDEV.
    3) echo '{"systemMessage": "The checks did not run: DDEV is not running (ddev start)."}' ;;
    *) exit 2 ;;
esac
