#!/bin/bash

set -e

for name in APP_KEY JWT_SECRET; do
    if [ -z "${!name}" ]; then
        echo "$name is not set. See .env.example." >&2
        exit 1
    fi
done

# A proxy on this server reaches the container from the container's own network,
# where nobody else has an address.
if [ -z "$TRUSTED_PROXIES" ]; then
    TRUSTED_PROXIES=$(ip -o addr show | awk '{ list = list sep $4; sep = "," } END { print list }')
    export TRUSTED_PROXIES
fi

echo "Waiting for the database..."
until reply=$(php artisan db:show --database=pgsql 2>&1); do
    echo "Next attempt in 5 seconds:$(echo "$reply" | tr -s '[:space:]' ' ' | cut -c1-300)"
    sleep 5
done

php artisan migrate --force

# Creates the first administrator if there is none, and prints the password.
# Existing accounts and client systems are never changed.
if [ "$APP_ENV" = "local" ] || [ "$APP_ENV" = "development" ] || [ "$RUN_SEED" = "true" ]; then
    php artisan db:seed --force
fi

php artisan optimize

# The commands above ran as root and may have written to the log or the cache.
chown -R www:www storage

echo "One System is ready."
exec /usr/bin/supervisord -c /etc/supervisor/conf.d/supervisord.conf
