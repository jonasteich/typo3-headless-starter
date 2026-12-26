#!/usr/bin/env bash
# After every deployment: schema, languages, caches and permissions. Safe to repeat.
set -euo pipefail
cd "$(dirname "$0")/.."

vendor/bin/typo3 cache:flush
vendor/bin/typo3 asset:publish
vendor/bin/typo3 extension:setup
# One line for each language pack hides the rest. Packages without one, such as those of the project, are named as failed.
vendor/bin/typo3 language:update --no-progress | { grep failed || true; }
vendor/bin/typo3 project:setup "$@"
vendor/bin/typo3 cache:flush
vendor/bin/typo3 cache:warmup
