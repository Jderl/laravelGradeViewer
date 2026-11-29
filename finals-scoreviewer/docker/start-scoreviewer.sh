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

score_snapshot=/etc/secrets/scoreviewer-scores.enc
if [ -f "$score_snapshot" ] && [ "${DB_SCHEMA:-public}" != "scoreviewer_app" ]; then
    echo "Set DB_SCHEMA=scoreviewer_app to deploy the private score snapshot." >&2
    exit 1
fi

if [ "${DB_SCHEMA:-public}" = "scoreviewer_app" ]; then
    if [ -f "$score_snapshot" ]; then
        install -o www-data -g www-data -m 600 "$score_snapshot" storage/app/private/scoreviewer-scores.enc
        su -s /bin/sh -c 'php artisan scores:deploy --snapshot=storage/app/private/scoreviewer-scores.enc --no-interaction' www-data
    else
        su -s /bin/sh -c 'php artisan scores:deploy --no-interaction' www-data
    fi
else
    su -s /bin/sh -c 'php artisan migrate --force --no-interaction' www-data
fi
exec apache2-foreground
