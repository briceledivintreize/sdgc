# syntax=docker/dockerfile:1
#
# Image unique (docs/01-architecture.md §13) : utilisée en CI, staging, production
# et, en Phase 10, sur le serveur Edge (APP_NODE_ROLE=edge).
#
#   docker build --target runtime -t sgdc-app .   # PHP-FPM : app, queue, scheduler
#   docker build --target web     -t sgdc-web .   # Caddy : HTTPS + fichiers statiques

# --- Base PHP avec les extensions nécessaires ---------------------------------
FROM php:8.4-fpm-alpine AS base

RUN apk add --no-cache icu-libs libpq libzip libpng libjpeg-turbo libwebp freetype \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev postgresql-dev libzip-dev \
        libpng-dev libjpeg-turbo-dev libwebp-dev freetype-dev linux-headers \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql intl zip gd bcmath pcntl opcache \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY docker/php/app.ini "$PHP_INI_DIR/conf.d/zz-app.ini"
WORKDIR /var/www/html

# --- Dépendances PHP (sans outils de développement) -----------------------------
FROM base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY . .
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev \
    && php artisan package:discover --ansi

# --- Ressources frontend --------------------------------------------------------
FROM node:24-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci --no-audit --no-fund
COPY vite.config.ts tsconfig.json ./
COPY resources resources
# Le contrôle de types est exécuté séparément en CI ; ici, uniquement le build.
RUN npx vite build

# --- Image applicative ----------------------------------------------------------
FROM base AS runtime
# docs/14 R172, R175 : pg_dump et pg_restore de la même version que le serveur.
USER root
RUN apk add --no-cache postgresql18-client
COPY --from=vendor --chown=www-data:www-data /var/www/html /var/www/html
COPY --from=assets --chown=www-data:www-data /app/public/build /var/www/html/public/build
COPY --chmod=755 docker/entrypoint.sh /usr/local/bin/entrypoint
RUN rm -rf tests docs node_modules .env .env.* \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs storage/backups bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache
USER www-data
ENTRYPOINT ["entrypoint"]
CMD ["php-fpm"]

# --- Serveur web (reverse proxy HTTPS + fichiers statiques) --------------------
FROM caddy:2-alpine AS web
COPY docker/caddy/Caddyfile docker/caddy/app.caddy /etc/caddy/
COPY --from=runtime /var/www/html/public /var/www/html/public

# --- Serveur web du prototype Edge (docs/16) ---------------------------------------
# Caddy avec un module DNS, pour obtenir un certificat public par défi DNS sans ouvrir
# de port (stratégie A). Fournisseur DNS choisi à la construction (D3) : Cloudflare par défaut.
FROM caddy:2-builder-alpine AS caddy-edge-builder
ARG CADDY_DNS_MODULE=github.com/caddy-dns/cloudflare
RUN xcaddy build --with ${CADDY_DNS_MODULE}

FROM caddy:2-alpine AS web-edge
COPY --from=caddy-edge-builder /usr/bin/caddy /usr/bin/caddy
COPY docker/caddy/app.caddy /etc/caddy/app.caddy
COPY docker/caddy/edge /etc/caddy/edge
COPY --from=runtime /var/www/html/public /var/www/html/public
