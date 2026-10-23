#!/bin/sh
set -e

cd /var/www/html

# Volume storage bisa saja kosong saat pertama kali dipasang
mkdir -p storage/app/private storage/app/public storage/framework/cache/data \
    storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

if [ -z "$APP_KEY" ]; then
    echo "APP_KEY belum diisi. Jalankan: docker compose run --rm app php artisan key:generate --show" >&2
    echo "lalu salin hasilnya ke APP_KEY di file .env" >&2
    exit 1
fi

php artisan optimize

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    php artisan migrate --force
fi

exec "$@"
