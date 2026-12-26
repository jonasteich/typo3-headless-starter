#!/usr/bin/env bash
# Runs the checks of the given parts and skips states that passed before. Used by the Git hooks and
# the stop hook of Claude Code. Has to work with bash 3.2 and the tools of macOS.
#
#   .githooks/checks.sh [--quick] [cms] [frontend] [e2e]
#   .githooks/checks.sh --state     only prints what identifies the current state of all files
#
# Exit codes: 0 passed, 1 failed, 3 DDEV is not running
set -uo pipefail
cd "$(dirname "$0")/.."
# Git clients with a window do not know the PATH of the shell.
PATH="$PATH:/opt/homebrew/bin:/usr/local/bin"

# The fixtures belong to both sides, and the browser tests depend on everything.
paths() {
    case $1 in
        cms) echo cms frontend/tests/fixtures ;;
        frontend) echo frontend ;;
        e2e) echo .ddev cms frontend e2e ;;
    esac
}

# Hash of all files Git does not ignore, with uncommitted changes. An index of its own leaves that of the user alone.
state() {
    local index hash
    index=$(mktemp)
    cp "${GIT_INDEX_FILE:-$(git rev-parse --git-path index)}" "$index" 2>/dev/null || rm -f "$index"
    # shellcheck disable=SC2046
    hash=$(export GIT_INDEX_FILE="$index"; git add -A -- $(paths "$1") 2>/dev/null && git ls-files -s -- $(paths "$1") | git hash-object --stdin)
    rm -f "$index"
    echo "$hash"
}

[ "${1:-}" != --state ] || { state e2e; exit; }

quick=''
[ "${1:-}" = --quick ] && { quick=--quick; shift; }

if [ "${IS_DDEV_PROJECT:-}" = true ]; then
    check() { bash .ddev/commands/web/check $quick "$1"; }
    browser() { echo 'The browser tests cannot run inside the container. Run "ddev e2e" on the computer.'; return 1; }
elif [ "$(ddev exec echo running 2>/dev/null </dev/null)" = running ]; then
    check() { ddev check $quick "$1"; }
    # Otherwise the browser tests may see an old cache or schema and pass without the change.
    browser() { ddev exec build/deploy.sh && ddev e2e; }
else
    echo 'DDEV is not running, nothing was checked. Run "ddev start", or "ddev setup" in a new clone.' >&2
    exit 3
fi

# One run at a time: they share test databases, build folder and the session of the editor. Whoever waits finds what
# the other run has passed. "mkdir" either creates the folder or fails, macOS has no "flock".
lock=$(git rev-parse --git-path checks.lock)
until mkdir "$lock" 2>/dev/null; do
    owner=$(cat "$lock/pid" 2>/dev/null)
    # Left behind by a run that was killed
    if [ -n "$owner" ]; then
        kill -0 "$owner" 2>/dev/null || { rm -rf "$lock"; continue; }
    elif [ -n "$(find "$lock" -mmin +1 2>/dev/null)" ]; then
        rm -rf "$lock"
        continue
    fi
    sleep 2
done
echo $$ > "$lock/pid"
trap 'rm -rf "$lock"' EXIT
trap 'exit 130' INT TERM

result=0
for part in "$@"; do
    if [ "$part" = e2e ] && [ $result != 0 ]; then
        echo 'The browser tests did not run, because the checks before them failed.' >&2
        continue
    fi
    current=$(state "$part")
    passed=$(git rev-parse --git-path "passed-$part")
    if [ -n "$current" ] && { [ "$(cat "$passed" 2>/dev/null)" = "$current" ] || { [ -n "$quick" ] && [ "$(cat "$passed-quick" 2>/dev/null)" = "$current" ]; }; }; then
        echo "$part: passed before, nothing changed since"
        continue
    fi
    if [ "$part" = e2e ]; then
        command='ddev e2e'
        output=$(browser 2>&1 </dev/null)
    else
        command="ddev check ${quick:+$quick }$part"
        output=$(check "$part" 2>&1 </dev/null)
    fi
    # shellcheck disable=SC2181
    if [ $? = 0 ]; then
        echo "$current" > "$passed${quick:+-quick}"
        echo "$part: passed"
        continue
    fi
    result=1
    {
        echo "\"$command\" fails. Fix the cause, do not weaken a check or test:"
        tail -n 80 <<< "$output"
        [ "$part" != e2e ] || echo 'New examples from ExamplePages.php only reach this installation with "ddev exec build/deploy.sh --renew-example".'
    } >&2
done
exit $result
