#!/bin/sh
set -eu

if [ -z "${APP_KEY:-}" ] && [ -n "${MARKETPLACE_SECRET:-}" ]; then
    # Render supplies a persistent random string. Laravel expects exactly 32 decoded bytes.
    APP_KEY=$(php -r 'echo "base64:", base64_encode(hash("sha256", getenv("MARKETPLACE_SECRET"), true));')
    export APP_KEY
    unset MARKETPLACE_SECRET
fi
: "${APP_KEY:?Set a persistent Laravel application key}"
case "$PORT" in
    ''|*[!0-9]*) echo "Expected a numeric PORT" >&2; exit 1 ;;
esac
if [ -n "${RENDER_EXTERNAL_URL:-}" ]; then
    export APP_URL="$RENDER_EXTERNAL_URL"
fi

printf 'Listen %s\n' "$PORT" > /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:[0-9]*>/<VirtualHost *:$PORT>/" /etc/apache2/sites-available/000-default.conf
if [ "${INITIALIZE_MARKETPLACE:-false}" = true ]; then
    php artisan marketplace:initialize --no-interaction
fi
exec apache2-foreground
