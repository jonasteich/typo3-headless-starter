#!/usr/bin/env bash
# After every deployment: schema, upgrade wizards, languages, permissions, reference index and caches. Safe to repeat.
set -euo pipefail
cd "$(dirname "$0")/.."

vendor/bin/typo3 cache:flush
vendor/bin/typo3 asset:publish
vendor/bin/typo3 extension:setup

# The wizards also write to settings.php: the Core misses the encryption key there, which is a variable here, and adds
# one. The file belongs to Git, so it comes back. "mv" never leaves half a file to a visitor.
settings=config/system/settings.php
cp -p "$settings" "$settings.bak"
trap 'mv -f "$settings.bak" "$settings"' EXIT
vendor/bin/typo3 upgrade:run --no-interaction
php -r '
    [$ours, $new] = [require $argv[1], require $argv[2]];
    unset($new["SYS"]["encryptionKey"]);
    if ($ours != $new) {
        echo "TODO: TYPO3 has changes for settings.php. Run \"ddev typo3 upgrade:run\", remove the encryptionKey, commit the rest.\n";
    }
' "$settings.bak" "$settings"
mv -f "$settings.bak" "$settings"
trap - EXIT

# One line for each language pack hides the rest. Packages without one, such as those of the project, are named as failed.
vendor/bin/typo3 language:update --no-progress | { grep failed || true; }
vendor/bin/typo3 project:setup "$@"
vendor/bin/typo3 cache:flush
# The website reads relations from it as well.
vendor/bin/typo3 referenceindex:update --quiet
vendor/bin/typo3 cache:warmup
