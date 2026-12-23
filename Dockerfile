FROM php:8.4-cli-alpine

RUN apk add --no-cache \
    git unzip libzip-dev icu-dev linux-headers \
    $PHPIZE_DEPS \
    && docker-php-ext-install zip intl pdo_mysql \
    && pecl install xdebug \
    && docker-php-ext-enable xdebug

# Configuration Xdebug pour la couverture de code
RUN echo "xdebug.mode=coverage" >> /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini \
    && echo "xdebug.start_with_request=yes" >> /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini

COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

RUN git config --global --add safe.directory /app

RUN addgroup -g 1000 appuser && \
    adduser -u 1000 -G appuser -s /bin/sh -D appuser

USER appuser

WORKDIR /app
