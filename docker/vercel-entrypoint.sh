#!/bin/sh
set -eu

if [ "${APP_ENV:-}" = "production" ]; then
    if [ -z "${APP_KEY:-}" ]; then
        echo "APP_KEY must be set for production." >&2
        exit 64
    fi

    if [ "${APP_DEBUG:-false}" != "false" ]; then
        echo "APP_DEBUG must be false in production." >&2
        exit 64
    fi

    if [ -z "${APP_URL:-}" ]; then
        echo "APP_URL must be set to the public HTTPS URL." >&2
        exit 64
    fi

    case "$APP_URL" in
        https://*) ;;
        *)
            echo "APP_URL must use HTTPS in production." >&2
            exit 64
            ;;
    esac

    if [ "${DB_CONNECTION:-}" != "pgsql" ]; then
        echo "DB_CONNECTION must be pgsql; SQLite is not persistent in Vercel containers." >&2
        exit 64
    fi

    if [ -z "${DB_URL:-}" ] && { [ -z "${DB_HOST:-}" ] || [ -z "${DB_DATABASE:-}" ] || [ -z "${DB_USERNAME:-}" ] || [ -z "${DB_PASSWORD:-}" ]; }; then
        echo "Set DB_URL or DB_HOST, DB_DATABASE, DB_USERNAME, and DB_PASSWORD for PostgreSQL." >&2
        exit 64
    fi

    case "${FILESYSTEM_DISK:-}" in
        s3|r2) ;;
        *)
            echo "FILESYSTEM_DISK must be s3 or r2; container-local storage is not persistent." >&2
            exit 64
            ;;
    esac

    if [ -z "${AWS_ACCESS_KEY_ID:-}" ] || [ -z "${AWS_SECRET_ACCESS_KEY:-}" ] \
        || [ -z "${AWS_DEFAULT_REGION:-}" ] || [ -z "${AWS_BUCKET:-}" ]; then
        echo "AWS_ACCESS_KEY_ID, AWS_SECRET_ACCESS_KEY, AWS_DEFAULT_REGION, and AWS_BUCKET are required for persistent object storage." >&2
        exit 64
    fi

    if [ "${FILESYSTEM_DISK}" = "r2" ] && [ -z "${AWS_ENDPOINT:-}" ]; then
        echo "AWS_ENDPOINT must be set when FILESYSTEM_DISK=r2." >&2
        exit 64
    fi
fi

port="${PORT:-10000}"

case "$port" in
    ''|*[!0-9]*)
        echo "PORT must be a numeric TCP port." >&2
        exit 64
        ;;
esac

if [ "$port" -lt 1 ] || [ "$port" -gt 65535 ]; then
    echo "PORT must be between 1 and 65535." >&2
    exit 64
fi

sed -i "s/10000/${port}/g" \
    /etc/apache2/ports.conf \
    /etc/apache2/sites-available/000-default.conf

exec "$@"
