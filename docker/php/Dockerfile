# syntax=docker/dockerfile:1

# ---------- Base común: PHP 8.4 + extensiones del stack ----------
FROM php:8.4-fpm-alpine AS base

ADD --chmod=0755 https://github.com/mlocati/docker-php-extension-installer/releases/latest/download/install-php-extensions /usr/local/bin/

# intl/opcache/zip: Symfony · pdo_pgsql: PostgreSQL · mongodb: ODM · redis: caché · amqp: Messenger + RabbitMQ
RUN install-php-extensions intl opcache zip pdo_pgsql mongodb redis amqp \
    && apk add --no-cache git unzip

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_HOME=/tmp/composer

# No anunciar la versión de PHP en la cabecera X-Powered-By (OWASP A05).
RUN echo "expose_php=Off" > "$PHP_INI_DIR/conf.d/zz-security.ini"

WORKDIR /app

# ---------- Desarrollo: con pcov para cobertura de pruebas ----------
FROM base AS dev

RUN install-php-extensions pcov \
    && cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"

# Más caché de rutas y de OPcache: en Windows cada lectura de la carpeta compartida es lenta.
COPY docker/php/conf.d/dev.ini $PHP_INI_DIR/conf.d/zz-dev.ini

ENV APP_ENV=dev

# ---------- Producción: sin dependencias de desarrollo (se endurecerá en la Fase 10) ----------
FROM base AS prod

RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

ENV APP_ENV=prod \
    APP_DEBUG=0

COPY composer.json composer.lock* ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-progress

COPY . .
RUN composer dump-autoload --no-dev --classmap-authoritative \
    && mkdir -p var && chown -R www-data:www-data var

USER www-data
