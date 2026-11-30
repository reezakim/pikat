#!/bin/sh
set -e

if ! grep -q '^APP_KEY=base64:' .env; then
    echo "APP_KEY belum diisi di .env. Lihat README bagian 'Menjalankan dari mesin baru'." >&2
    exit 1
fi

php artisan migrate --force
php artisan view:cache
# Foto model dan aset. Aman diulang saat container dinyalakan lagi.
[ -L public/storage ] || php artisan storage:link
chown -R www-data:www-data storage bootstrap/cache

exec "$@"
