FROM php:8.2-fpm-alpine

RUN apk add --no-cache $PHPIZE_DEPS curl-dev linux-headers \
    && docker-php-ext-install curl \
    && pecl install redis \
    && docker-php-ext-enable redis

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --no-interaction --no-progress --no-scripts

COPY . .
RUN composer dump-autoload --optimize \
    && php artisan package:discover --ansi

EXPOSE 8000
CMD ["sh", "-c", "rm -f bootstrap/cache/*.php && php artisan package:discover --ansi && php artisan serve --host=0.0.0.0 --port=8000"]
