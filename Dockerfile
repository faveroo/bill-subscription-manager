FROM node:24-bookworm-slim AS node-runtime

FROM php:8.5-cli

RUN apt-get update && apt-get install -y \
    git unzip curl \
    libzip-dev libonig-dev libxml2-dev \
    libpng-dev libjpeg-dev libfreetype6-dev libicu-dev \
    libpq-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install \
        pdo pdo_pgsql pdo_mysql \
        mbstring zip exif pcntl bcmath gd intl \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2.11 /usr/bin/composer /usr/bin/composer
COPY --from=node-runtime /usr/local/bin/node /usr/local/bin/node
COPY --from=node-runtime /usr/local/lib/node_modules/npm /usr/local/lib/node_modules/npm
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

WORKDIR /var/www
COPY . .

RUN COMPOSER_MEMORY_LIMIT=-1 composer install --no-dev --optimize-autoloader --no-scripts
RUN php artisan wayfinder:generate --with-form

# 🔥 Build do frontend
RUN npm ci && npm run build

# 🔥 Permissões corretas
RUN chown -R www-data:www-data storage bootstrap/cache

# 🔥 Limpar e cachear config
RUN php artisan config:clear
RUN php artisan route:cache
RUN php artisan view:cache

EXPOSE 10000

CMD php artisan migrate --force --seed && php artisan serve --host=0.0.0.0 --port=${PORT}
