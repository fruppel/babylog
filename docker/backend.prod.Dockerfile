# Babylog production image — a single FrankenPHP container that serves both the
# Symfony API (/api/*) and the pre-built React SPA (everything else).
# Build context is the repo root: docker build -f docker/backend.prod.Dockerfile .

# --- Stage 1a: build the user-facing React SPA -------------------------------
FROM node:24-alpine AS frontend-build
WORKDIR /fe
COPY frontend/package.json frontend/package-lock.json* ./
RUN npm ci
COPY frontend/ ./
RUN npm run build
# -> /fe/dist

# --- Stage 1b: build the admin React SPA (served at /admin/) -----------------
FROM node:24-alpine AS frontend-admin-build
WORKDIR /fe-admin
COPY frontend-admin/package.json frontend-admin/package-lock.json ./
RUN npm ci
COPY frontend-admin/ ./
RUN npm run build
# -> /fe-admin/dist (assets use base path /admin/)

# --- Stage 2: Symfony app on FrankenPHP -------------------------------------
FROM dunglas/frankenphp:php8.4-trixie

RUN install-php-extensions \
    pdo_mysql \
    intl \
    opcache \
    zip

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
ENV APP_ENV=prod

WORKDIR /app

# Install PHP dependencies (no dev tooling, optimized autoloader). Scripts are
# skipped at build time — cache warmup runs at deploy with secrets present.
COPY backend/composer.json backend/composer.lock backend/symfony.lock ./
RUN composer install --no-dev --optimize-autoloader --no-scripts --no-interaction --prefer-dist

# Application code, then the built SPAs into the web root.
COPY backend/ ./
COPY --from=frontend-build /fe/dist/ ./public/
COPY --from=frontend-admin-build /fe-admin/dist/ ./public/admin/
COPY docker/Caddyfile.prod /etc/frankenphp/Caddyfile

# Re-run the autoloader dump now that all source is present.
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative
