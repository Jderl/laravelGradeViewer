#!/bin/sh
set -eu

: "${APP_KEY:?Set APP_KEY in Render environment variables}"

if [ "${DB_CONNECTION:-}" != "pgsql" ]; then
    echo "Set DB_CONNECTION=pgsql for the hosted PostgreSQL database." >&2
    exit 1
fi

case "${DB_URL:-}" in
    postgres://*|postgresql://*) ;;
    *)
        echo "Set DB_URL to the hosted PostgreSQL connection string." >&2
        exit 1
        ;;
esac

case "${APP_URL:-}" in
    ''|https://YOUR-SERVICE.onrender.com)
        if [ -n "${RENDER_EXTERNAL_URL:-}" ]; then
            export APP_URL="$RENDER_EXTERNAL_URL"
        fi
        ;;
esac

su -s /bin/sh -c 'php artisan migrate --force --no-interaction' www-data
exec apache2-foreground
