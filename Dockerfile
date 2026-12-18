# syntax=docker/dockerfile:1

# --- PHP dependencies ---------------------------------------------------------
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --optimize --no-dev --classmap-authoritative

# --- Runtime: nginx + php-fpm --------------------------------------------------
FROM serversideup/php:8.4-fpm-nginx

USER root
RUN install-php-extensions intl gd
COPY --chown=www-data:www-data --from=vendor /app /var/www/html
USER www-data

# serversideup image runs migrations / caches on start when AUTORUN_ENABLED=true
ENV PHP_OPCACHE_ENABLE=1 \
    AUTORUN_ENABLED=true \
    AUTORUN_LARAVEL_MIGRATION_ISOLATION=false \
    SSL_MODE=off
