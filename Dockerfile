# syntax=docker/dockerfile:1

FROM php:8.3.37-apache-bookworm AS php-base

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libcurl4 \
        libfreetype6 \
        libicu72 \
        libjpeg62-turbo \
        libonig5 \
        libpng16-16 \
        libpq5 \
        libwebp7 \
        libxml2 \
        libzip4 \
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
    && apt-get purge -y --auto-remove \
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
    && rm -rf /var/lib/apt/lists/*

# Apache mod_php ignores public/.user.ini, so the limits live in the PHP config itself.
# PDF receipts need ~115 MB to render; uploads allow images up to 5 MB and documents up to 10 MB.
RUN printf '%s\n' \
        'memory_limit=256M' \
        'upload_max_filesize=12M' \
        'post_max_size=16M' \
        > /usr/local/etc/php/conf.d/zz-liga-topskor.ini

FROM php-base AS vendor

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY composer.json composer.lock ./

RUN composer install \
    --no-dev \
    --prefer-dist \
    --no-interaction \
    --no-progress \
    --no-scripts

FROM vendor AS autoload

WORKDIR /var/www/html

COPY . .

RUN composer dump-autoload \
    --optimize \
    --no-dev \
    --no-scripts

FROM node:22-bookworm-slim AS frontend

WORKDIR /app

COPY package.json package-lock.json ./

RUN npm ci

COPY . .

COPY --from=vendor \
    /var/www/html/vendor \
    ./vendor

RUN npm run build

FROM php-base AS runtime

WORKDIR /var/www/html

COPY --from=vendor \
    --chown=www-data:www-data \
    /var/www/html/vendor \
    ./vendor

COPY --chown=www-data:www-data . .

COPY --from=autoload \
    --chown=www-data:www-data \
    /var/www/html/vendor/composer \
    ./vendor/composer

COPY --from=frontend \
    --chown=www-data:www-data \
    /app/public/build \
    ./public/build

RUN php artisan package:discover --ansi \
    && php artisan filament:assets --no-interaction \
    && mkdir -p \
        storage/app/public \
        storage/framework/cache \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && php artisan storage:link --force \
    && chown -R www-data:www-data \
        storage \
        bootstrap/cache

EXPOSE 80

VOLUME ["/var/www/html/storage/logs"]

CMD ["apache2-foreground"]
