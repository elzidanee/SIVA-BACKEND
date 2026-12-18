#!/bin/sh
# Starts one SIVA process: web (default), worker or scheduler. Any other command runs as given,
# e.g. `php artisan demo:reset --force`.
set -e

cd /var/www/html

prepare() {
    php artisan config:cache
    php artisan route:cache
    php artisan event:cache
}

case "$1" in
    web)
        prepare
        if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
            php artisan migrate --force
        fi
        # Seeds the demo on the first start (no claims yet); later starts leave the data alone.
        if [ "${SEED_IF_EMPTY:-false}" = "true" ]; then
            php artisan demo:reset --if-empty --force
        fi
        sed -i "s/listen 8080;/listen ${PORT:-8080};/" /etc/nginx/http.d/default.conf
        exec supervisord -c /etc/supervisord.conf
        ;;
    worker)
        prepare
        exec su-exec www-data php artisan queue:work --sleep=1 --tries=3 --max-time=3600
        ;;
    scheduler)
        prepare
        exec su-exec www-data php artisan schedule:work
        ;;
    *)
        exec "$@"
        ;;
esac
