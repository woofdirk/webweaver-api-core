# Test and dev environment for webweaver-api-core: the PHP of the shared host (8.3), with the extensions
# CodeIgniter 4 needs, and Composer. Not deployed anywhere.
FROM php:8.3-cli

RUN apt-get update && apt-get install -y --no-install-recommends \
        libicu-dev \
        libzip-dev \
        unzip \
        git \
    && docker-php-ext-install intl mysqli zip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
