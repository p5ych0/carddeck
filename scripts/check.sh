#!/usr/bin/env bash
set -euo pipefail

if [[ ${1:-} != --container ]]; then
    cd -- "$(dirname -- "$0")/.."
    CUID=${CUID:-$(id -u)}
    CGID=${CGID:-$(id -g)}
    export CUID CGID
    exec docker compose -f docker-compose.yml run --rm --no-deps -T php
fi

: "${PUID:?Missing container UID}" "${PGID:?Missing container GID}"
if [[ $(id -u) != "$PUID" || $(id -g) != "$PGID" || $EUID == 0 ]]; then
    echo 'Expected a non-root container user matching CUID and CGID.' >&2
    exit 1
fi

# Composer writes vendor and its lock in the short-lived container only.
work=$(mktemp -d)
cd "$work"
tar -C /source --exclude=vendor --exclude=.state --exclude=.phpunit.cache --exclude=examples/trainer/composer.lock \
    -cf - composer.json phpunit.xml LICENSE src tests scripts examples | tar -xf -
if [[ -f /source/composer.lock ]]; then
    cp /source/composer.lock .
fi

php scripts/doctor.php
composer --version
composer validate --strict
composer install --no-interaction --prefer-dist --no-progress
composer check-platform-reqs
if [[ ${2:-} == --coverage ]]; then
    php --ri pcov
    composer check:coverage
else
    composer check
fi
