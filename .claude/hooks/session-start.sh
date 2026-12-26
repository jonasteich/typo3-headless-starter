#!/usr/bin/env bash
# The output becomes part of the conversation, also again after it was summarised.
input=''
[ -t 0 ] || input=$(cat)
cd "${CLAUDE_PROJECT_DIR:-$(dirname "$0")/../..}" || exit 0

# What the stop hook compares with. Only once: the same session starts again when it is resumed or summarised.
started=$(git rev-parse --git-path "claude-session-$(sed -n 's/.*"session_id": *"\([A-Za-z0-9-]*\)".*/\1/p' <<< "$input" | head -n 1)")
[ -f "$started" ] || .githooks/checks.sh --state > "$started"
find "$(dirname "$started")" -maxdepth 1 -name 'claude-session-*' -mtime +30 -delete

echo 'Project rules active: the hooks and skills of this project are loaded.'
echo 'If the conversation was summarised, reload the skills you need right now (pitfalls, acceptance) and read the task again.'
[ "$(git config core.hooksPath)" = .githooks ] || echo 'The Git hooks are not active: git config core.hooksPath .githooks'
[ -d cms/vendor ] || echo 'The project is not set up yet: ddev setup'
exit 0
