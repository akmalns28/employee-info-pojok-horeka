# syntax=docker/dockerfile:1.7

FROM dunglas/frankenphp:1-php8.4-bookworm AS php-base

WORKDIR /var/www/html

RUN install-php-extensions bcmath exif gd intl opcache pcntl pdo_mysql redis zip \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-employee-info-poho.ini

FROM php-base AS vendor

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --no-interaction --no-progress --no-scripts --no-autoloader

COPY app ./app
COPY database/factories ./database/factories
COPY database/seeders ./database/seeders
RUN composer dump-autoload --optimize --no-dev --no-scripts

FROM node:22-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

COPY resources ./resources
COPY public ./public
COPY vite.config.js ./
RUN npm run build

FROM php-base AS app

COPY artisan composer.json ./
COPY app ./app
COPY bootstrap ./bootstrap
COPY config ./config
COPY database ./database
COPY public ./public
COPY resources ./resources
COPY routes ./routes
COPY --from=vendor /var/www/html/vendor ./vendor
COPY --from=assets /app/public/build ./public/build
COPY docker/Caddyfile /etc/frankenphp/Caddyfile
COPY --chmod=755 docker/entrypoint.sh /usr/local/bin/employee-info-poho-entrypoint

RUN mkdir -p storage/app/private storage/app/public storage/framework/cache/data \
        storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && ln -s ../storage/app/public public/storage \
    && php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache

USER www-data

EXPOSE 8080
HEALTHCHECK --interval=15s --timeout=5s --start-period=75s --retries=3 \
    CMD curl --fail --silent --max-time 4 http://127.0.0.1:8080/up || exit 1

ENTRYPOINT ["employee-info-poho-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile", "--adapter", "caddyfile"]
