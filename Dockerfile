# Zonely - local development image (PHP 8.3 on Ubuntu 24.04, same PHP build as the VPS guide).
# Used by docker-compose.yml:  docker compose up --build   ->  http://localhost:8000

# 1) Compiled CSS/JS
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
RUN npm run build

# 2) PHP dependencies
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-scripts

# 3) Runtime
FROM ubuntu:24.04
ENV DEBIAN_FRONTEND=noninteractive PHP_CLI_SERVER_WORKERS=8
RUN apt-get update \
 && apt-get install -y --no-install-recommends \
      php8.3-cli php8.3-pgsql php8.3-redis php8.3-mbstring php8.3-xml php8.3-curl \
      php8.3-gd php8.3-zip php8.3-intl php8.3-bcmath php8.3-sqlite3 \
      postgresql-client curl ca-certificates \
 && rm -rf /var/lib/apt/lists/*
WORKDIR /var/www/html
COPY --from=vendor /app /var/www/html
COPY --from=assets /app/public/build /var/www/html/public/build
COPY docker/entrypoint.sh /usr/local/bin/zonely-entrypoint
# strip Windows line endings in case the repo was checked out with CRLF
RUN sed -i "s/\r$//" /usr/local/bin/zonely-entrypoint
RUN chmod +x /usr/local/bin/zonely-entrypoint artisan \
 && rm -f bootstrap/cache/*.php \
 && php artisan package:discover --ansi
EXPOSE 8000
ENTRYPOINT ["zonely-entrypoint"]
CMD ["serve"]
