# Satu service: frontend statis di "/" dan API Laravel di "/api".
FROM dunglas/frankenphp:1-php8.3

RUN install-php-extensions pdo_mysql bcmath zip intl opcache
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app/backend
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader --prefer-dist

COPY backend/ ./
COPY frontend/ /app/frontend/
COPY docker/Caddyfile /etc/caddy/Caddyfile
COPY docker/php.ini /usr/local/etc/php/conf.d/uploads.ini
COPY docker/start.sh /usr/local/bin/start.sh

RUN composer dump-autoload --no-dev --optimize

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    CACHE_STORE=file \
    SESSION_DRIVER=file \
    QUEUE_CONNECTION=sync

CMD ["sh", "/usr/local/bin/start.sh"]
