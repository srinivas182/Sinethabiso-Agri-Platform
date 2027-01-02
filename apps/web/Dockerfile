# One image for web, worker and clock. Which one it is, the start command decides.
FROM node:22-alpine AS screens
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
RUN npm run build

FROM composer:2 AS libraries
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-scripts

FROM dunglas/frankenphp:1-php8.4
RUN install-php-extensions pdo_pgsql redis pcntl intl opcache zip gd \
	&& mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-tshala.ini"
COPY docker/Caddyfile /etc/frankenphp/Caddyfile
WORKDIR /app
COPY --from=libraries /app /app
COPY --from=screens /app/public/build /app/public/build
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
	&& php artisan package:discover \
	&& useradd --uid 1000 --create-home tshala \
	&& chown -R tshala:tshala storage bootstrap/cache /data/caddy /config/caddy \
	&& setcap CAP_NET_BIND_SERVICE=+eip /usr/local/bin/frankenphp
ARG APP_BUILD=local
ENV APP_BUILD=$APP_BUILD OCTANE_SERVER=frankenphp MAX_REQUESTS=1000
USER tshala
ENTRYPOINT ["/app/docker/start.sh"]
CMD ["web"]
