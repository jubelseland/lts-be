# syntax=docker/dockerfile:1

FROM php:8.3-apache-bookworm AS php-base

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libcurl4-openssl-dev \
        libfreetype6-dev \
        libicu-dev \
        libjpeg62-turbo-dev \
        libonig-dev \
        libpng-dev \
        libpq-dev \
        libwebp-dev \
        libxml2-dev \
        libzip-dev \
        unzip \
    && docker-php-ext-configure gd \
        --with-freetype \
        --with-jpeg \
        --with-webp \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        curl \
        exif \
        gd \
        intl \
        mbstring \
        opcache \
        pcntl \
        pdo_pgsql \
        simplexml \
        zip \
    && php -r 'if (!extension_loaded("gd") || !function_exists("imagewebp") || !(gd_info()["WebP Support"] ?? false)) { fwrite(STDERR, "GD WebP support is missing\n"); exit(1); } echo "GD WebP support OK\n";' \
    && a2enmod rewrite headers \
    && sed -ri -e "s!/var/www/html!${APACHE_DOCUMENT_ROOT}!g" \
        /etc/apache2/sites-available/*.conf \
        /etc/apache2/apache2.conf \
        /etc/apache2/conf-available/*.conf \
    && printf '%s\n' \
        '<Directory /var/www/html/public>' \
        '    AllowOverride All' \
        '    Require all granted' \
        '</Directory>' \
        > /etc/apache2/conf-available/laravel.conf \
    && a2enconf laravel \
    && printf '%s\n' \
        'upload_max_filesize = 20M' \
        'post_max_size = 25M' \
        'memory_limit = 256M' \
        > /usr/local/etc/php/conf.d/uploads.ini \
    && rm -rf /var/lib/apt/lists/*


# Composer dependencies first.
# Filament/Vite CSS imports files from vendor/.

FROM php-base AS backend

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY composer.json composer.lock ./

RUN composer install \
    --no-dev \
    --prefer-dist \
    --no-interaction \
    --no-progress \
    --optimize-autoloader \
    --no-scripts

COPY . .

RUN composer dump-autoload \
        --optimize \
        --no-dev \
    && php artisan package:discover --ansi \
    && mkdir -p \
        storage/app/public \
        storage/framework/cache \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && php artisan storage:link || true


# Vite build after vendor exists.

FROM node:22-bookworm-slim AS frontend

WORKDIR /app

COPY package.json package-lock.json ./

RUN npm ci

COPY . .

COPY --from=backend /var/www/html/vendor ./vendor

RUN npm run build


FROM php-base AS runtime

ARG VCS_REF

LABEL org.opencontainers.image.revision="${VCS_REF}"

WORKDIR /var/www/html

COPY --from=backend --chown=www-data:www-data \
    /var/www/html \
    /var/www/html

COPY --from=frontend --chown=www-data:www-data \
    /app/public/build \
    /var/www/html/public/build

RUN chown -R www-data:www-data \
        /var/www/html/storage \
        /var/www/html/bootstrap/cache

EXPOSE 80

CMD ["apache2-foreground"]
