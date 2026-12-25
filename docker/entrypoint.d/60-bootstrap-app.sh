#!/bin/sh
# Runs on every container start, AFTER migrations (50-laravel-automations.sh).
# The serversideup entrypoint SOURCES this file: never use `exit` in here.

# Seeds an empty demo or testing database. The command itself refuses everywhere else.
if [ "${AUTORUN_ENABLED:-false}" = "true" ]; then
    php "${APP_BASE_DIR:-/var/www/html}/artisan" app:bootstrap || echo "WARNING: 'php artisan app:bootstrap' failed (continuing)"
fi
