#!/usr/bin/env bash
# Stop hook: Claude only finishes when all checks and the browser tests pass for what this session has changed.
# States that passed before are skipped. Has to work with bash 3.2 and the tools of macOS.
input=''
[ -t 0 ] || input=$(cat)
cd "${CLAUDE_PROJECT_DIR:-$(dirname "$0")/../..}" || exit 0

value() { sed -n "s/.*\"$1\": *\"\{0,1\}\([A-Za-z0-9-]*\).*/\1/p" <<< "$input" | head -n 1; }
# A plan changes nothing.
[ "$(value permission_mode)" != plan ] || exit 0

# Without a change since the start of the session, for example after a question, there is nothing to prove.
# Whatever is already broken belongs to somebody else, and nobody has asked for a repair.
state=$(.githooks/checks.sh --state)
started=$(git rev-parse --git-path "claude-session-$(value session_id)")
[ "$(cat "$started" 2>/dev/null)" != "$state" ] || exit 0

.githooks/checks.sh cms frontend e2e >/dev/null
result=$?
failed=$(git rev-parse --git-path claude-failed)
[ $result != 0 ] || { rm -f "$failed"; exit 0; }

# Claude had its chance and changed nothing since. Repeating the same message would only cost time.
if [ "$(value stop_hook_active)" = true ] && [ "$(cat "$failed" 2>/dev/null)" = "$state" ]; then
    echo '{"systemMessage": "NOT DONE: the checks still fail or did not run. Run .githooks/checks.sh cms frontend e2e to see why."}'
    exit 0
fi
echo "$state" > "$failed"
[ $result != 3 ] || echo 'Start it with "ddev start". If that is not possible, say first in your answer that nothing was checked.' >&2
echo 'If you cannot or should not fix this, for example because it is not part of the task, change nothing and report it.' >&2
exit 2
