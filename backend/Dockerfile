FROM php:8.4-cli-alpine

# pdo_pgsql for PostgreSQL access
RUN apk add --no-cache --virtual .build-deps postgresql-dev \
    && apk add --no-cache postgresql-libs \
    && docker-php-ext-install pdo_pgsql \
    && apk del .build-deps

# Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Install dependencies (cached layer when composer files don't change)
COPY composer.json composer.lock symfony.lock ./
ENV COMPOSER_ALLOW_SUPERUSER=1
RUN composer install --no-scripts --no-progress --no-interaction --prefer-dist

# App code
COPY . ./
RUN composer dump-autoload --optimize --no-dev || composer dump-autoload --optimize

COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

EXPOSE 8000

ENTRYPOINT ["docker-entrypoint.sh"]
CMD ["php", "-S", "0.0.0.0:8000", "-t", "public", "public/index.php"]
