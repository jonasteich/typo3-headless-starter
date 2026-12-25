#!/usr/bin/env bash
# Unit tests, then functional tests. The testing framework gives every functional class its own installation and
# database, so each one runs in its own process. With arguments, a single process passes them on to the functional ones.
#
#   composer test                          everything
#   composer test -- --filter teaser       some tests, also takes the path of a file
#   UPDATE_FIXTURES=1 composer test        writes the JSON the tests of the website use
set -euo pipefail
cd "$(dirname "$0")/.."

run() {
    vendor/bin/phpunit -c build/phpunit/FunctionalTests.xml --cache-directory "var/cache/phpunit-functional/${1:-single}" "${@:2}"
}
run_class() {
    local name output
    name=$(sed 's#^packages/##; s#/Tests/Functional/#: #; s#\.php$##' <<< "$1")
    SECONDS=0
    if output=$(run "$(tr -c 'a-zA-Z0-9\n' _ <<< "$1")" "$1" 2>&1); then
        echo "ok     ${SECONDS}s $name"
    else
        printf '%s\n\nFAILED %ss %s\n' "$output" "$SECONDS" "$name"
        return 1
    fi
}
export -f run run_class

status=0
if [ $# -gt 0 ]; then
    run single "$@" || status=$?
else
    # Calculations without TYPO3 and database: packages/*/Tests/Unit. None exist at the beginning.
    if [ -n "$(find packages/*/Tests/Unit -name '*Test.php' 2>/dev/null | head -n 1)" ]; then
        vendor/bin/phpunit -c build/phpunit/UnitTests.xml --no-progress || status=1
    fi
    # Each process needs up to 600 MB together with its database. 1 GB stays free, otherwise the system stops MariaDB
    # in the middle of the tests, or a container of another project.
    processes=$(awk -v cores="$(nproc)" '/MemAvailable/ { n = int(($2 - 1000000) / 600000); print n < 1 ? 1 : (n > cores ? cores : n) }' /proc/meminfo)
    # The longest first, so that no process waits for it at the end.
    find packages/*/Tests/Functional -name '*Test.php' -printf '%s %p\n' | sort -rn | cut -d' ' -f2- \
        | xargs -P "$processes" -I{} bash -c 'run_class "$1"' _ {} || status=1
    [ $status = 0 ] || echo "Some tests failed, search above for FAILED. Repeat one: composer test -- --filter <name of the test>"
fi
if [ -n "${UPDATE_FIXTURES:-}" ]; then
    echo "Read every change to the fixtures, each one reaches the website: git diff frontend/tests/fixtures"
fi
exit $status
