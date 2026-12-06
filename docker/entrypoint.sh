#!/bin/sh
# SPDX-License-Identifier: Apache-2.0
# SPDX-FileCopyrightText: 2026 MIDDAG
#
# demo-standalone image entrypoint. Prepares the runtime (var/, vendor, SQLite)
# and dispatches the command: `serve` (HTTP) or `worker` (`messenger:consume`
# over the durable Doctrine transport and the scheduler transport).
# Any other argument runs as a raw command (e.g. `composer test`).
set -e

# Runtime dirs (var/ is gitignored: SQLite + logs live here).
mkdir -p shells/standalone/var/log/demo/system

# APP_ENV, APP_DEBUG and DATABASE_URL come from the environment (Dockerfile /
# compose); shells/standalone/.env files are read the Symfony way when present.

# A dev bind mount may bring a tree without vendor: install on demand.
if [ ! -f vendor/autoload.php ]; then
    composer install --no-interaction --no-progress --prefer-dist
fi

# Create, migrate and seed the SQLite DB on every web boot. install:db is
# idempotent: on a new DB it creates and seeds it; on an existing DB it adds
# what newer schema versions bring and re-applies the demo users' capabilities,
# while the help-desk seed is skipped once agents exist.
prepare_db() {
    php shells/standalone/bin/console install:db
    php shells/standalone/bin/console seed:demo
}

# The worker does not install the DB: it waits for the web service to create it
# (avoids a first-boot race).
wait_db() {
    i=0
    while [ ! -f shells/standalone/var/demo.sqlite ] && [ "$i" -lt 30 ]; do
        sleep 1
        i=$((i + 1))
    done
}

case "$1" in
    serve)
        prepare_db
        exec php -S 0.0.0.0:8080 -t shells/standalone/public shells/standalone/public/index.php
        ;;
    worker)
        wait_db
        # Bounded run: exit after an hour or at 128 MB, and let the restart
        # policy start a fresh process (no leaked memory or stale state).
        exec php shells/standalone/bin/console messenger:consume async scheduler_default --time-limit=3600 --memory-limit=128M
        ;;
    *)
        exec "$@"
        ;;
esac
