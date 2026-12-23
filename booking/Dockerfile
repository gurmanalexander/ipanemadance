# syntax=docker/dockerfile:1

FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --ignore-scripts
COPY vite.config.js ./
COPY resources resources
RUN npx vite build

# Nginx и PHP-FPM с готовыми расширениями intl, pdo_pgsql, pcntl и OPcache.
FROM webdevops/php-nginx:8.3 AS app
ENV WEB_DOCUMENT_ROOT=/app/public PHP_DISPLAY_ERRORS=0 PHP_EXPOSE_PHP=0 LOG_CHANNEL=stderr
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . .
COPY --from=assets /app/public/build public/build
RUN mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs \
    && composer dump-autoload --optimize --no-dev \
    && chown -R application:application storage bootstrap/cache
EXPOSE 80
HEALTHCHECK --interval=5s --timeout=3s --start-period=20s CMD curl -fsS http://localhost/up || exit 1
