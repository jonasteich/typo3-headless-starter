#!/usr/bin/env bash
# Stop hook: Claude can only finish when the checks of the changed side pass. Skips states that passed before.
set -uo pipefail
cd "${CLAUDE_PROJECT_DIR:-$(dirname "$0")/../..}"

if [ "${IS_DDEV_PROJECT:-}" = true ]; then
    run() { bash -c "cd /var/www/html/$1 && $2"; }
elif [ "$(ddev exec echo running 2>/dev/null)" = running ]; then
    run() { ddev exec "cd /var/www/html/$1 && $2"; }
else
    # Without a running project nothing can be checked. Say so instead of blocking.
    echo '{"systemMessage": "The checks did not run: DDEV is not running (ddev start)."}'
    exit 0
fi

# The fixtures belong to both sides.
check() {
    local side=$1 command=$2 passed=.git/claude-check-$1 state output
    state=$(git ls-files -co --exclude-standard -z -- "$side" frontend/tests/fixtures | xargs -0 sha1sum 2>/dev/null | sha1sum | cut -d' ' -f1)
    [ "$(cat "$passed" 2>/dev/null)" = "$state" ] && return 0
    if output=$(run "$side" "$command" 2>&1); then
        echo "$state" > "$passed"
        return 0
    fi
    {
        echo "\"$command\" fails in $side/. Fix the cause, do not weaken a check or test:"
        tail -n 80 <<< "$output"
    } >&2
    return 1
}

result=0
check cms 'composer check' || result=2
check frontend 'npm run check' || result=2
exit $result
