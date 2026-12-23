# syntax=docker/dockerfile:1

# Build the Laravel/Vite assets with the same locked Node dependencies as CI.
FROM node:22-bookworm-slim AS frontend
WORKDIR /build
COPY package.json package-lock.json ./
RUN npm ci --ignore-scripts --no-audit --no-fund
COPY vite.config.js ./
COPY resources ./resources
COPY public ./public
RUN npm run build

# PHP 8.4 is required here because config/database.php uses Pdo\Mysql,
# introduced in PHP 8.4. The application itself accepts PHP ^8.3.
FROM php:8.4-apache-bookworm AS runtime

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public \
    PORT=10000 \
    COMPOSER_ALLOW_SUPERUSER=1

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        ca-certificates \
        default-mysql-client \
        libcurl4-openssl-dev \
        libfreetype6-dev \
        libicu-dev \
        libjpeg62-turbo-dev \
        libonig-dev \
        libpng-dev \
        libwebp-dev \
        libxml2-dev \
        libzip-dev \
        supervisor \
        unzip \
    && rm -rf /var/lib/apt/lists/*

RUN set -eux; \
    extensions="bcmath curl dom exif gd intl mbstring opcache pcntl pdo_mysql simplexml sockets xml xmlreader xmlwriter zip"; \
    missing=""; \
    for extension in $extensions; do \
        check="$extension"; \
        if [ "$extension" = "opcache" ]; then check="Zend OPcache"; fi; \
        if ! php -r "exit(extension_loaded('$check') ? 0 : 1);"; then \
            missing="$missing $extension"; \
        fi; \
    done; \
    if [ -n "$missing" ]; then \
        for extension in $missing; do \
            if [ "$extension" = "gd" ]; then \
                docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp; \
            fi; \
        done; \
        docker-php-ext-install -j"$(nproc)" $missing; \
    fi

RUN php -r '$required = ["bcmath", "curl", "dom", "exif", "gd", "intl", "mbstring", "Zend OPcache", "pcntl", "pdo_mysql", "simplexml", "sockets", "xml", "xmlreader", "xmlwriter", "zip"]; foreach ($required as $extension) { if (! extension_loaded($extension)) { fwrite(STDERR, "Missing PHP extension: {$extension}\n"); exit(1); } }' \
    && a2enmod expires headers rewrite
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /var/www/html
COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-progress \
    --prefer-dist \
    --optimize-autoloader \
    --no-scripts

COPY . .
COPY --from=frontend /build/public/build ./public/build
COPY docker/apache-vhost.conf.template /etc/apache2/sites-available/000-default.conf.template
COPY docker/mpm-prefork.conf /etc/apache2/mods-available/mpm_prefork.conf
COPY docker/php-production.ini /usr/local/etc/php/conf.d/zz-production.ini
COPY docker/supervisord.conf /etc/supervisor/conf.d/logefacile.conf
COPY docker/entrypoint.sh /usr/local/bin/logefacile-entrypoint

RUN chmod 0755 /usr/local/bin/logefacile-entrypoint \
    && mkdir -p \
        storage/app/private \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 10000
ENTRYPOINT ["/usr/local/bin/logefacile-entrypoint"]
