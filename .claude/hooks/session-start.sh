#!/usr/bin/env bash
# The output becomes part of the conversation, also again after it was summarised.
cd "${CLAUDE_PROJECT_DIR:-$(dirname "$0")/../..}" || exit 0

echo 'Project rules active: the hooks and skills of this project are loaded.'
echo 'If the conversation was summarised, reload the skills you need right now (pitfalls, acceptance) and read the task again.'
[ "$(git config core.hooksPath)" = .githooks ] || echo 'The Git hooks are not active: git config core.hooksPath .githooks'
[ -d cms/vendor ] || echo 'The project is not set up yet: ddev setup'
exit 0
