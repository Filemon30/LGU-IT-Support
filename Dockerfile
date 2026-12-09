# syntax=docker/dockerfile:1

FROM php:8.3-apache-bookworm AS php-base

WORKDIR /var/www/html

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git \
        libicu-dev \
        libonig-dev \
        libsqlite3-dev \
        libzip-dev \
        unzip \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath intl mbstring opcache pcntl pdo_mysql pdo_sqlite zip \
    && a2enmod rewrite proxy proxy_http proxy_wstunnel \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && rm -rf /var/lib/apt/lists/*

COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf

FROM php-base AS dependencies

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1

COPY composer.json composer.lock ./

RUN composer install --no-dev --prefer-dist --no-interaction --no-progress \
    --no-scripts --no-autoloader

COPY . .

# The Windows checkout uses "admin", but its PHP namespace is "Admin".
# Normalize only the container copy before generating Linux autoload paths.
RUN mkdir -p \
        storage/app/private \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && if [ -d app/Http/Controllers/admin ]; then \
        mv app/Http/Controllers/admin app/Http/Controllers/Admin; \
    fi \
    && composer dump-autoload --no-dev --optimize --no-interaction --no-scripts \
    && php artisan package:discover --ansi

FROM node:22-bookworm-slim AS assets

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

# Include Blade templates and vendor pagination views in Tailwind's source scan.
COPY --from=dependencies /var/www/html/ ./

# Only public browser configuration belongs in build arguments, never secrets.
ARG VITE_REVERB_APP_KEY=local-app-key
ARG VITE_REVERB_HOST=localhost
ARG VITE_REVERB_PORT=8080
ARG VITE_REVERB_SCHEME=http

RUN npm run build

FROM php-base AS app

COPY --from=dependencies /var/www/html/ ./
COPY --from=assets /app/public/build/ ./public/build/

RUN ln -s /var/www/html/storage/app/public public/storage \
    && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD ["php", "-r", "exit(@file_get_contents('http://127.0.0.1/up') === false ? 1 : 0);"]

CMD ["sh", "-c", "php artisan reverb:start --host=0.0.0.0 --port=8080 & apache2-foreground"]
