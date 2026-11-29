#!/bin/sh
set -eu

: "${APP_KEY:?Set APP_KEY in the hosting service variables}"

case "${APP_URL:-}" in
    ''|https://YOUR-SERVICE.onrender.com)
        if [ -n "${RENDER_EXTERNAL_URL:-}" ]; then
            export APP_URL="$RENDER_EXTERNAL_URL"
        elif [ -n "${RAILWAY_PUBLIC_DOMAIN:-}" ]; then
            export APP_URL="https://$RAILWAY_PUBLIC_DOMAIN"
        fi
        ;;
esac

score_snapshot=/etc/secrets/scoreviewer-scores.enc
if [ "${DB_CONNECTION:-}" != "mysql" ] && [ -z "${DB_URL:-}" ]; then
    export SCOREVIEWER_FILE_ONLY=true
fi

case "${SCOREVIEWER_FILE_ONLY:-false}" in
    true|'(true)'|TRUE|'(TRUE)')
        if [ ! -s "$score_snapshot" ]; then
            echo "CSV mode requires scoreviewer-scores.enc under Environment > Secret Files." >&2
            exit 1
        fi

        export SESSION_DRIVER=file CACHE_STORE=file QUEUE_CONNECTION=sync APP_MAINTENANCE_DRIVER=file
        install -o www-data -g www-data -m 600 "$score_snapshot" storage/app/private/scoreviewer-scores.enc
        su -s /bin/sh -c 'php artisan scores:deploy --no-interaction' www-data
        exec apache2-foreground
        ;;
esac

if [ "${DB_CONNECTION:-}" = "mysql" ]; then
    : "${DB_HOST:?Set DB_HOST to the MySQL-compatible database hostname}"
    : "${DB_DATABASE:?Set DB_DATABASE to the database name}"
    : "${DB_USERNAME:?Set DB_USERNAME to the database user}"
    if [ -n "${DB_URL:-}" ]; then
        echo "Remove DB_URL when using the MySQL connection fields." >&2
        exit 1
    fi

    su -s /bin/sh -c 'php artisan migrate --force --no-interaction' www-data
    exec apache2-foreground
fi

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
