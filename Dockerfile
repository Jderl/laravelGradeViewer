FROM composer:2 AS composer
FROM php:8.3-apache-bookworm

ENV PORT=10000
WORKDIR /var/www/scoreviewer

RUN apt-get update \
    && apt-get install -y --no-install-recommends ca-certificates libpq-dev unzip \
    && docker-php-ext-install pdo_mysql pdo_pgsql \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod rewrite \
    && printf 'Listen ${PORT}\n' > /etc/apache2/ports.conf

COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY finals-scoreviewer/docker/scoreviewer.conf /etc/apache2/sites-available/000-default.conf
COPY --chmod=755 finals-scoreviewer/docker/start-scoreviewer.sh /usr/local/bin/start-scoreviewer
COPY finals-scoreviewer/ ./

RUN mkdir -p storage/app/private storage/app/public storage/framework/cache/data \
        storage/framework/sessions storage/framework/views storage/logs \
    && COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader \
    && composer check-platform-reqs --no-dev \
    && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 10000
CMD ["start-scoreviewer"]
