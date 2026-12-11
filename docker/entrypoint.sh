#!/bin/sh
set -eu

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
