FROM php:8.2-fpm
RUN apt-get update && apt-get install -y --no-install-recommends git unzip libzip-dev libicu-dev     && docker-php-ext-install pdo_mysql bcmath intl opcache zip     && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html/backend
CMD ["php-fpm"]
