FROM php:8.3-fpm-alpine

RUN apk add --no-cache \
        git \
        icu-dev \
        libzip-dev \
        postgresql-dev \
        unzip \
        $PHPIZE_DEPS \
    && docker-php-ext-install -j"$(nproc)" bcmath intl opcache pcntl pdo_pgsql zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del $PHPIZE_DEPS

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-hospital.ini

WORKDIR /var/www/html

CMD ["php-fpm", "-F"]
