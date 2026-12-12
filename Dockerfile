# syntax=docker/dockerfile:1
#
# Equilibra.gov — production image: PHP 8.4-FPM + Nginx (supervisord) in one
# container. The same image runs the web app, the queue worker and the
# scheduler (CONTAINER_ROLE). Front-end assets are committed (public/css,
# public/vendor): no Node in the image.

# --- PHP dependencies (no dev) -------------------------------------------------
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist \
        --no-scripts --no-autoloader --ignore-platform-req=ext-*
COPY . .
RUN composer dump-autoload --no-dev --optimize --no-scripts

# --- Runtime ---------------------------------------------------------------------
FROM php:8.4-fpm-bookworm

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions bcmath intl zip pdo_mysql opcache pcntl gd exif \
    && apt-get update \
    && apt-get install -y --no-install-recommends nginx supervisor curl \
    && rm -rf /var/lib/apt/lists/* \
    && rm -f /etc/nginx/sites-enabled/default

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-equilibra.ini
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-equilibra.conf
COPY docker/nginx.conf /etc/nginx/conf.d/equilibra.conf
# Standalone supervisord config (the entrypoint passes it with -c).
COPY docker/supervisord.conf /etc/supervisor/conf.d/equilibra.conf
COPY docker/entrypoint.sh /usr/local/bin/equilibra-entrypoint
RUN chmod +x /usr/local/bin/equilibra-entrypoint

WORKDIR /var/www/html
COPY --chown=www-data:www-data . .
COPY --chown=www-data:www-data --from=vendor /app/vendor ./vendor
RUN rm -f .env && php artisan package:discover --ansi \
    && chown -R www-data:www-data bootstrap/cache storage

# storage/ (uploads, logs, sessions, compiled views) lives in a named volume.
VOLUME ["/var/www/html/storage"]
EXPOSE 8080

ENTRYPOINT ["equilibra-entrypoint"]
CMD ["serve"]
