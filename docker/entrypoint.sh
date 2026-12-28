#!/bin/sh
# Refuses to start without a key, caches the settings of this container, then runs the command
set -eu

# Without a key Laravel can read no session, cookie or encrypted value
if [ -z "${APP_KEY:-}" ]; then
    echo 'APP_KEY is not set.' >&2
    exit 1
fi

php artisan config:cache --no-interaction
php artisan route:cache --no-interaction

# Hands over to the image's own entrypoint, which runs the command
exec docker-php-entrypoint "$@"
