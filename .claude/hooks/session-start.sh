#!/usr/bin/env bash
# The output becomes part of the conversation, also again after it was summarised.
cd "${CLAUDE_PROJECT_DIR:-$(dirname "$0")/../..}" || exit 0

echo 'Projektregeln aktiv: Hooks und Skills dieses Projekts sind geladen.'
echo 'Wurde das Gespräch zusammengefasst, lade die Skills neu, die du gerade brauchst (fallstricke, abnahme), und lies die Aufgabe noch einmal.'
[ "$(git config core.hooksPath)" = .githooks ] || echo 'Die Git-Hooks sind nicht aktiv: git config core.hooksPath .githooks'
[ -d cms/vendor ] || echo 'Das Projekt ist noch nicht eingerichtet: ddev setup'
exit 0
