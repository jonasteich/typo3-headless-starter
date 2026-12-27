#!/usr/bin/env bash
# First installation on an empty database. Reads the database connection from the environment.
#
#   ADMIN_PASSWORD='…' build/setup.sh             production: homepage, roles, admin account
#   ADMIN_PASSWORD='…' build/setup.sh --example   also the example page the end-to-end tests need
set -euo pipefail
cd "$(dirname "$0")/.."
# On servers the variables are in this file. TYPO3 reads it itself, but the shell needs them as well.
if [ -f .env ]; then set -a; . ./.env; set +a; fi
: "${ADMIN_PASSWORD:?Set ADMIN_PASSWORD (at least 8 characters, upper and lower case, digit, special character)}"
# TYPO3 checks this too, but only after it has created the tables, and the next attempt needs an empty database.
for pattern in '.{8}' '[A-Z]' '[a-z]' '[0-9]' '[^A-Za-z0-9]'; do
    grep -qE "$pattern" <<< "$ADMIN_PASSWORD" || { echo 'ADMIN_PASSWORD needs at least 8 characters, upper and lower case, digit, special character' >&2; exit 1; }
done

# "typo3 setup" replaces settings.php by factory settings, but ours belongs to the project.
settings=config/system/settings.php
backup=$(mktemp)
cp "$settings" "$backup"
trap 'cat "$backup" > "$settings"; rm -f "$backup"' EXIT

TYPO3_SETUP_ADMIN_PASSWORD="$ADMIN_PASSWORD" vendor/bin/typo3 setup --force --no-interaction \
    --driver=mysqli --host="$TYPO3_DB_HOST" --port="${TYPO3_DB_PORT:-3306}" --dbname="$TYPO3_DB_NAME" \
    --username="$TYPO3_DB_USER" --admin-username="${ADMIN_USERNAME:-admin}" --admin-email="${ADMIN_EMAIL:-admin@example.com}" \
    --project-name=TYPO3 --server-type=other

cat "$backup" > "$settings"
# Must come first: the setup cached a container that knows nothing about the project.
vendor/bin/typo3 cache:flush
vendor/bin/typo3 setup:begroups:default --groups=Editor --no-interaction
build/deploy.sh "$@"
