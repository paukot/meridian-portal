# syntax=docker/dockerfile:1

# Stages:
#   base       -> PHP runtime and the extensions the app needs (shared by every stage)
#   vendor     -> Composer dependencies and application code
#   assets     -> Vite client build (Node and npm only live here)
#   build      -> application code and built assets, ready to copy
#   production -> slim runtime without Composer, Node or npm

############################################
# base
############################################
FROM serversideup/php:8.5-frankenphp-alpine AS base

USER root
# pcntl and posix -> Horizon, gd -> DomPDF, intl -> number and date formatting.
# install-php-extensions skips anything the image already has.
RUN install-php-extensions pdo_pgsql pgsql redis pcntl posix intl gd zip

USER www-data
WORKDIR /var/www/html

############################################
# vendor
############################################
FROM base AS vendor

# Dependencies first: this layer is reused until composer.json or composer.lock change.
COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

# There is no .env, database or Redis at build time, so package discovery must not need them.
# .dockerignore leaves out the content of storage/, so create the directories it expects.
COPY --chown=www-data:www-data . .
RUN mkdir -p storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && APP_ENV=production CACHE_STORE=array SESSION_DRIVER=array composer dump-autoload --no-dev --optimize --no-interaction

############################################
# assets (needs PHP and vendor/ because the Wayfinder plugin runs artisan)
############################################
FROM vendor AS assets

USER root
RUN apk add --no-cache nodejs npm

# The .env file is not part of the image, so VITE_* values must be passed as build args.
ARG VITE_APP_NAME="Meridian B2B"
ENV VITE_APP_NAME=$VITE_APP_NAME

RUN npm ci
RUN APP_ENV=production CACHE_STORE=array SESSION_DRIVER=array npm run build

############################################
# build: everything the runtime needs, in one directory
############################################
FROM vendor AS build

COPY --from=assets --chown=www-data:www-data /var/www/html/public/build ./public/build

############################################
# production: the image that is deployed
############################################
FROM base AS production

LABEL org.opencontainers.image.title="Meridian B2B" \
      org.opencontainers.image.description="Meridian B2B wholesale portal (Laravel, FrankenPHP, PostgreSQL)"

USER root
COPY docker/entrypoint.d/ /etc/entrypoint.d/
RUN chmod -R 755 /etc/entrypoint.d/ \
    && rm -f /usr/bin/composer /usr/local/bin/composer

USER www-data
COPY --from=build --chown=www-data:www-data /var/www/html /var/www/html

# The worker and scheduler run no web server and override this in their compose file.
ENV HEALTHCHECK_PATH=/up
HEALTHCHECK --interval=10s --timeout=5s --start-period=60s --start-interval=2s --retries=6 \
    CMD curl --fail --silent --show-error --max-time 4 -o /dev/null "http://127.0.0.1:${CADDY_HTTP_PORT:-8080}${HEALTHCHECK_PATH}" || exit 1
