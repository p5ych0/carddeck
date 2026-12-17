#!/usr/bin/env bash
set -euo pipefail

cd -- "$(dirname -- "$0")/.."
php examples/deal.php
php examples/custom-deck.php
php examples/dynamic-decks.php
composer --working-dir=examples/trainer validate --strict
composer --working-dir=examples/trainer install --no-interaction --no-progress
composer --working-dir=examples/trainer check-platform-reqs
composer --working-dir=examples/trainer run demo
php scripts/check-trainer.php
