# Kode sumber. Build production (INSTALL_DEV=false) membuang tes, dokumen, dan data demo di tahap ini,
# jadi tidak tertinggal di lapisan image akhir.
# Versi image dipin. Naikkan dengan sadar, lalu jalankan suite tes penuh.
FROM php:8.4.28-apache AS source
ARG INSTALL_DEV=true
WORKDIR /src
COPY . .
RUN if [ "$INSTALL_DEV" != "true" ]; then \
        rm -rf tests docs phpunit.xml docker/postgres docker-compose*.yml .env*.example *.md; \
    fi

# Aset Vite (suara notifikasi, tur demo, dan skripnya). Hanya hasil public/build yang dibawa ke image akhir.
FROM node:24.24.0-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json vite.config.js ./
RUN npm ci --no-audit --no-fund
COPY resources/js ./resources/js
COPY resources/css ./resources/css
COPY resources/sounds ./resources/sounds
RUN npm run build

FROM php:8.4.28-apache

COPY --from=mlocati/php-extension-installer:2.13.4 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions bcmath exif gd intl opcache pdo_pgsql zip \
    && a2enmod rewrite \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
# pcntl untuk reverb:start (SIGINT dan SIGTERM). Lapisan sendiri, supaya ekstensi di atas tetap memakai cache build.
RUN install-php-extensions pcntl

COPY --from=composer:2.11.3 /usr/bin/composer /usr/bin/composer
COPY docker/uploads.ini $PHP_INI_DIR/conf.d/zz-pikat-uploads.ini
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf

WORKDIR /var/www/html

# Dependensi dev ikut dipasang pada build demo, supaya tes dapat dijalankan di containernya.
# ARG di sini, bukan di atas, supaya lapisan ekstensi PHP tetap memakai cache.
ARG INSTALL_DEV=true
COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-scripts --no-autoloader --prefer-dist $([ "$INSTALL_DEV" = "true" ] || echo --no-dev)

COPY --from=source /src ./
COPY --from=assets /app/public/build ./public/build
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && composer dump-autoload --optimize $([ "$INSTALL_DEV" = "true" ] || echo --no-dev) \
    && php artisan filament:assets \
    && chown -R www-data:www-data storage bootstrap/cache \
    && sed -i 's/\r$//' docker/entrypoint.sh && chmod +x docker/entrypoint.sh

ENTRYPOINT ["/var/www/html/docker/entrypoint.sh"]
CMD ["apache2-foreground"]
