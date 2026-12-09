# Image produksi BengkelPro. Konteks build: akar repositori.
FROM node:24-alpine AS assets
WORKDIR /app
RUN npm install -g pnpm@12
COPY api/package.json api/pnpm-lock.yaml api/pnpm-workspace.yaml ./
RUN PLAYWRIGHT_SKIP_BROWSER_DOWNLOAD=1 pnpm install --frozen-lockfile
COPY api/ ./
RUN pnpm build

FROM composer:2 AS vendor
WORKDIR /app
COPY api/composer.json api/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --ignore-platform-reqs --no-interaction
COPY api/ ./
RUN composer dump-autoload --no-dev --optimize --no-scripts

FROM dunglas/frankenphp:1-php8.4-alpine
RUN install-php-extensions pdo_mysql pcntl intl opcache zip && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
WORKDIR /app
COPY --from=vendor /app ./
COPY --from=assets /app/public/build ./public/build
RUN mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache /data /config
USER www-data
ENV SERVER_NAME=:8000
EXPOSE 8000
