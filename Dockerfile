# syntax=docker/dockerfile:1

########## Stage 1: builder ##########
# ponytail: composer.lock butuh PHP >=8.4 (symfony v8.2, pest v5, phpunit 13); CI pakai PHP 8.5. 8.3 gagal di composer install.
FROM php:8.5-cli-alpine AS builder

RUN apk add --no-cache \
        git \
        unzip \
        icu-dev \
        libpng-dev \
        libjpeg-turbo-dev \
        libwebp-dev \
        libzip-dev \
        postgresql-dev \
        oniguruma-dev

COPY --from=node:22-alpine /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-alpine /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

RUN docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_pgsql \
        pgsql \
        bcmath \
        intl \
        gd \
        exif \
        zip \
        pcntl
# opcache sudah built-in aktif pada PHP 8.5; docker-php-ext-install opcache error di 8.5.

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install --prefer-dist --no-interaction --no-progress --no-scripts --optimize-autoloader

COPY package.json package-lock.json ./
RUN npm ci

COPY . .

RUN mkdir -p storage/framework/views/compiled \
    && composer dump-autoload --optimize --no-interaction \
    && APP_ENV=production APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= DB_CONNECTION=pgsql php artisan package:discover --ansi \
    && APP_ENV=production APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= DB_CONNECTION=pgsql php artisan wayfinder:generate --with-form --no-interaction \
    && APP_ENV=production APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= DB_CONNECTION=pgsql npm run build \
    && rm -rf node_modules

########## Stage 2: runtime ##########
# ponytail: harus cocok ABI dengan builder (extensions disalin dari builder).
FROM php:8.5-fpm-alpine AS runtime

RUN apk add --no-cache \
        icu-libs \
        libpng \
        libjpeg-turbo \
        libwebp \
        libzip \
        postgresql-libs \
        oniguruma

COPY --from=builder /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=builder /usr/local/etc/php/conf.d/docker-php-ext-*.ini /usr/local/etc/php/conf.d/

RUN { \
        echo 'opcache.enable=1'; \
        echo 'opcache.enable_cli=0'; \
        echo 'opcache.memory_consumption=256'; \
        echo 'opcache.interned_strings_buffer=16'; \
        echo 'opcache.max_accelerated_files=20000'; \
        echo 'opcache.validate_timestamps=0'; \
        echo 'opcache.save_comments=1'; \
    } > /usr/local/etc/php/conf.d/opcache.ini

WORKDIR /var/www/html

COPY --from=builder /var/www/html /var/www/html

RUN mkdir -p \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
        /var/www/public-shared \
    && chown -R www-data:www-data storage bootstrap/cache /var/www/public-shared \
    && chmod -R 775 storage bootstrap/cache /var/www/public-shared

COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm"]

EXPOSE 9000
