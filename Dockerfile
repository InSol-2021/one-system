# --- PHP packages, exactly the versions in composer.lock ----------------------
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
# composer.json lists this folder as a package source.
COPY packages/laravel-cas-client-package/composer.json packages/laravel-cas-client-package/
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress --ignore-platform-reqs
COPY app app
COPY database database
RUN composer dump-autoload --no-dev --no-scripts --optimize --ignore-platform-reqs

# --- CSS, JavaScript and fonts, exactly the versions in package-lock.json ------
FROM node:24-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.js ./
COPY resources resources
# Tailwind also looks for class names in these.
COPY app app
COPY --from=vendor /app/vendor/laravel/framework/src/Illuminate/Pagination vendor/laravel/framework/src/Illuminate/Pagination
RUN npm run build

# --- The SDK archives that the documentation offers, from the current source ---
FROM alpine:3 AS downloads
WORKDIR /app
RUN apk add --no-cache zip
COPY scripts/build-sdk-downloads.sh scripts/
COPY packages packages
RUN scripts/build-sdk-downloads.sh

# --- The image that runs: no build tools, no git, no Composer, no Node ---------
FROM php:8.3-fpm-alpine
WORKDIR /var/www/html

RUN apk add --no-cache bash curl icu-libs libpq nginx supervisor \
    && apk add --no-cache --virtual .build-tools $PHPIZE_DEPS icu-dev postgresql-dev \
    && docker-php-ext-install bcmath intl pcntl pdo_pgsql \
    && apk del .build-tools \
    && addgroup -g 1000 www \
    && adduser -u 1000 -G www -s /sbin/nologin -D www \
    && mkdir -p /var/log/supervisor \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY docker/php/one-system.ini $PHP_INI_DIR/conf.d/one-system.ini
COPY docker/php/fpm-pool.conf /usr/local/etc/php-fpm.d/zz-one-system.conf
COPY docker/nginx/nginx.conf /etc/nginx/nginx.conf
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY docker/supervisor/supervisord.conf /etc/supervisor/conf.d/supervisord.conf
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh

# Only what the application needs. Secrets come from the environment at run time.
COPY artisan composer.json ./
COPY app app
COPY bootstrap bootstrap
COPY config config
COPY database database
COPY public public
COPY resources resources
COPY routes routes
COPY storage storage
COPY --from=vendor /app/vendor vendor
COPY --from=assets /app/public/build public/build
COPY --from=downloads /app/public/downloads public/downloads

# The code belongs to root. The web process ("www") can only write to storage, so
# a hole in the application does not let anybody change the application.
RUN chmod +x /usr/local/bin/entrypoint.sh \
    && chmod -R u=rwX,go=rX . \
    && chown -R www:www storage \
    && php artisan package:discover

EXPOSE 80

# Goes through nginx and PHP. /health/database also checks the database.
HEALTHCHECK --interval=30s --timeout=10s --start-period=60s --retries=3 \
    CMD curl -fsS http://localhost/health || exit 1

# Starts as root to open port 80 and to prepare storage. PHP and the workers run
# as "www", see docker/php/fpm-pool.conf and docker/supervisor/supervisord.conf.
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
