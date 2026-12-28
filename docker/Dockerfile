# syntax=docker/dockerfile:1.28.0

# Composer, the extension installer and Node.js, copied into the PHP stages
FROM composer:2.11.4 AS composer
FROM mlocati/php-extension-installer:2.13.4 AS php-extension-installer
FROM node:24.24.0-trixie-slim AS node

# PHP-FPM with the extensions Laravel and MySQL need. The app user keeps the UID that owns the
# files in the production storage volume
FROM php:8.5.14-fpm-trixie AS base

COPY --from=php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/

# Debian drops superseded package versions, so apt pins would break later builds
# hadolint ignore=DL3008
RUN install-php-extensions bcmath exif gd pcntl pdo_mysql zip \
 && apt-get update \
 && apt-get install -y --no-install-recommends unzip \
 && rm -rf /var/lib/apt/lists/* \
 && groupadd --gid 1000 app \
 && useradd --uid 1000 --gid app --create-home app

COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY docker/php/app.ini /usr/local/etc/php/conf.d/zz-app.ini

WORKDIR /var/www/html

ENV COMPOSER_HOME=/tmp/composer

# Node.js next to PHP, because Vite's Wayfinder plugin calls artisan
FROM base AS toolchain

COPY --from=node /usr/local/bin/node /usr/local/bin/
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules

ENV NPM_CONFIG_FUND=false NPM_CONFIG_AUDIT=false NPM_CONFIG_UPDATE_NOTIFIER=false

RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
 && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

# PHP-FPM, Vite and the tools for docker/development.yaml; the source is mounted
FROM toolchain AS development

RUN chown app:app /var/www/html

USER app

COPY --chown=app:app composer.json composer.lock package.json package-lock.json ./

RUN composer install --no-interaction --prefer-dist --no-scripts

# Tools add their caches to node_modules as whichever host user the dev container runs as
RUN --mount=type=cache,target=/home/app/.npm,uid=1000,gid=1000 npm ci \
 && chmod 1777 node_modules

EXPOSE 5173

CMD ["php-fpm", "-F"]

# Production dependencies, an optimised class map and the assets
FROM toolchain AS build

COPY composer.json composer.lock ./

RUN --mount=type=cache,target=/tmp/composer/cache \
    composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader

COPY package.json package-lock.json ./

RUN --mount=type=cache,target=/root/.npm npm ci

COPY . .

RUN composer dump-autoload --no-dev --optimize --no-interaction \
 && npm run build \
 && rm -rf node_modules

# PHP-FPM, the scheduler and the migrations in one non-root image; its caches are built at start
FROM base AS runtime

# The commit the image was built from; /api/health reports it
ARG APP_VERSION=dev

ENV APP_ENV=production APP_DEBUG=false APP_VERSION=${APP_VERSION}

COPY docker/php/production.ini /usr/local/etc/php/conf.d/zz-production.ini
COPY --chmod=755 docker/entrypoint.sh /usr/local/bin/app-entrypoint
COPY --from=build /var/www/html /var/www/html

# The app can write its caches, logs and uploads, and never its own code
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
 && chown -R app:app bootstrap/cache storage

USER app

# Docker marks the container unhealthy when PHP-FPM stops accepting connections; the scheduler
# has a check of its own in compose.yaml
HEALTHCHECK --interval=10s --timeout=3s --start-period=20s --retries=3 \
  CMD ["php", "-r", "exit(@fsockopen('127.0.0.1', 9000) ? 0 : 1);"]

ENTRYPOINT ["app-entrypoint"]

CMD ["php-fpm", "-F"]

# nginx as its own non-root user on port 8080, with the public folder and the assets baked in
FROM nginxinc/nginx-unprivileged:1.31.7-alpine3.24 AS nginx

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=build /var/www/html/public /var/www/html/public

EXPOSE 8080

# Docker marks the container unhealthy when nginx stops answering; Traefik routes healthy ones only
HEALTHCHECK --interval=10s --timeout=3s --start-period=10s --retries=3 \
  CMD ["wget", "-q", "--spider", "http://127.0.0.1:8080/nginx-health"]
