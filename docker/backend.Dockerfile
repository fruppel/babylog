# Babylog backend runtime: FrankenPHP (Caddy + PHP 8.4) for Symfony.
FROM dunglas/frankenphp:php8.4-trixie

# PHP extensions Symfony + Doctrine/MySQL need.
RUN install-php-extensions \
    pdo_mysql \
    intl \
    opcache \
    zip

# Composer (managed entirely inside the container — the host has no PHP/Composer).
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1

# Plain-HTTP dev server config (no auto-HTTPS).
COPY Caddyfile /etc/frankenphp/Caddyfile

WORKDIR /app
