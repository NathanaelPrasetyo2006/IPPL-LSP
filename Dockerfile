# syntax=docker/dockerfile:1

# 1 = tanpa paket dev (production). 0 = ikut paket dev (faker dkk), dibutuhkan untuk db:seed.
ARG COMPOSER_NO_DEV=1

# ---------------------------------------------------------------------------
# Dependensi PHP (composer)
# ---------------------------------------------------------------------------
FROM composer:2 AS vendor
ARG COMPOSER_NO_DEV
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-scripts --no-autoloader --prefer-dist

# ---------------------------------------------------------------------------
# Build aset frontend (Vite + React + Tailwind)
# ---------------------------------------------------------------------------
FROM node:22-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
# ziggy-js di-resolve dari vendor/tightenco/ziggy (lihat tsconfig.json)
COPY --from=vendor /app/vendor/tightenco/ziggy ./vendor/tightenco/ziggy
COPY vite.config.js tsconfig.json components.json ./
COPY resources ./resources
COPY public ./public
RUN npm run build

# ---------------------------------------------------------------------------
# Runtime PHP-FPM (app + queue worker)
# ---------------------------------------------------------------------------
# versi patch dikunci supaya cache image lama tidak terpakai; 8.5.12 sudah memuat fix CVE-2026-109618 dan CVE-2026-109619
FROM php:8.5.12-fpm-alpine AS app

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql intl zip bcmath opcache pcntl \
    && apk add --no-cache postgresql-client

# dideklarasikan setelah instal ekstensi supaya gantinya tidak membuat ekstensi di-compile ulang
ARG COMPOSER_NO_DEV
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini

WORKDIR /var/www/html

COPY --from=vendor /app/vendor ./vendor
COPY . .
COPY --from=assets /app/public/build ./public/build

RUN composer dump-autoload --optimize --no-interaction \
    && sed -i 's/\r$//' docker/entrypoint.sh \
    && chmod +x docker/entrypoint.sh \
    && mkdir -p storage/app/private storage/app/public storage/framework/cache/data \
        storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

USER www-data

ENTRYPOINT ["docker/entrypoint.sh"]
CMD ["php-fpm"]

# ---------------------------------------------------------------------------
# Web server (nginx) — melayani file statis di public/ dan meneruskan PHP ke app
# ---------------------------------------------------------------------------
FROM nginx:1.30-alpine AS web
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=app /var/www/html/public /var/www/html/public
