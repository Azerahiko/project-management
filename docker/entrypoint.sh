#!/bin/sh
set -e

APP_DIR=/var/www/html
SHARED_DIR=/var/www/public-shared

mkdir -p \
    "$APP_DIR/storage/app/public" \
    "$APP_DIR/storage/framework/cache/data" \
    "$APP_DIR/storage/framework/sessions" \
    "$APP_DIR/storage/framework/views" \
    "$APP_DIR/storage/logs" \
    "$APP_DIR/bootstrap/cache" \
    "$SHARED_DIR"

chown -R www-data:www-data "$APP_DIR/storage" "$APP_DIR/bootstrap/cache" "$SHARED_DIR"
chmod -R 775 "$APP_DIR/storage" "$APP_DIR/bootstrap/cache" "$SHARED_DIR"

php artisan storage:link --force || true

# Hanya container app (php-fpm) yang menulis ke volume public_shared,
# agar queue worker tidak balapan menghapus/menyalin saat app sedang sync.
if [ "$1" = "php-fpm" ]; then
    rm -rf "$SHARED_DIR"/* "$SHARED_DIR"/.[!.]* "$SHARED_DIR"/..?* 2>/dev/null || true
    cp -a "$APP_DIR/public/." "$SHARED_DIR/"
    chown -R www-data:www-data "$SHARED_DIR"
    chmod -R 775 "$SHARED_DIR"
fi

exec "$@"
