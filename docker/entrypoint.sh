#!/bin/sh
set -e

# Salah isi .env (APP_KEY, APP_URL, APP_DEBUG) menghentikan container di sini dengan pesan di docker logs.
if ! php artisan pikat:periksa-env; then
    echo "Container berhenti: .env belum benar (lihat pesan di atas)." >&2
    exit 1
fi

php artisan migrate --force
php artisan view:cache
# Foto model dan aset. Aman diulang saat container dinyalakan lagi.
[ -L public/storage ] || php artisan storage:link
chown -R www-data:www-data storage bootstrap/cache

exec "$@"
