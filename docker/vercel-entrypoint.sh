#!/bin/sh
set -eu

if [ -n "${SORA_S3_ACCESS_KEY_ID:-}" ]; then
    AWS_ACCESS_KEY_ID="$SORA_S3_ACCESS_KEY_ID"
    export AWS_ACCESS_KEY_ID
fi

if [ -n "${SORA_S3_SECRET_ACCESS_KEY:-}" ]; then
    AWS_SECRET_ACCESS_KEY="$SORA_S3_SECRET_ACCESS_KEY"
    export AWS_SECRET_ACCESS_KEY
fi

report_environment_variable() {
    if [ -n "$2" ]; then
        printf '%s: SET\n' "$1"
    else
        printf '%s: MISSING\n' "$1"
    fi
}

report_environment_variable SORA_S3_ACCESS_KEY_ID "${SORA_S3_ACCESS_KEY_ID:-}"
report_environment_variable SORA_S3_SECRET_ACCESS_KEY "${SORA_S3_SECRET_ACCESS_KEY:-}"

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

    check_storage_variable() {
        case "$1" in
            AWS_ACCESS_KEY_ID) value="${AWS_ACCESS_KEY_ID:-}" ;;
            AWS_SECRET_ACCESS_KEY) value="${AWS_SECRET_ACCESS_KEY:-}" ;;
            AWS_DEFAULT_REGION) value="${AWS_DEFAULT_REGION:-}" ;;
            AWS_BUCKET) value="${AWS_BUCKET:-}" ;;
            *) return 2 ;;
        esac

        if [ -n "$value" ]; then
            printf '%s: SET\n' "$1"
        else
            printf '%s: MISSING\n' "$1"
            return 1
        fi
    }

    missing_storage_variables=0
    check_storage_variable AWS_ACCESS_KEY_ID || missing_storage_variables=1
    check_storage_variable AWS_SECRET_ACCESS_KEY || missing_storage_variables=1
    check_storage_variable AWS_DEFAULT_REGION || missing_storage_variables=1
    check_storage_variable AWS_BUCKET || missing_storage_variables=1

    if [ "$missing_storage_variables" -ne 0 ]; then
        echo "Persistent object storage environment check failed." >&2
        exit 64
    fi

    if [ "${FILESYSTEM_DISK}" = "r2" ] && [ -z "${AWS_ENDPOINT:-}" ]; then
        echo "AWS_ENDPOINT must be set when FILESYSTEM_DISK=r2." >&2
        exit 64
    fi

    if [ -n "${AWS_ENDPOINT:-}" ]; then
        case "$AWS_ENDPOINT" in
            https://*) ;;
            *)
                echo "AWS_ENDPOINT must use HTTPS in production." >&2
                exit 64
                ;;
        esac

        if [ "${AWS_USE_PATH_STYLE_ENDPOINT:-false}" != "true" ]; then
            echo "Set AWS_USE_PATH_STYLE_ENDPOINT=true for custom S3-compatible endpoints such as Supabase Storage." >&2
            exit 64
        fi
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
