FROM php:8.4.29-cli

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libzip-dev \
    && docker-php-ext-install pdo_mysql zip pcntl \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/backend

COPY docker/entrypoint.sh /usr/local/bin/mytir-entrypoint
RUN chmod +x /usr/local/bin/mytir-entrypoint

EXPOSE 8000

ENTRYPOINT ["mytir-entrypoint"]
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
