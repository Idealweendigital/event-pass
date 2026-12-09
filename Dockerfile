FROM php:8.5-fpm-bookworm AS php-base
COPY public/fonts/Vazirmatn-Regular.ttf /usr/local/share/fonts/truetype/eventpass/Vazirmatn-Regular.ttf

RUN set -eux; \
    printf '%s\n' \
    'Types: deb' \
    'URIs: http://mirror.famaserver.com/debian' \
    'Suites: bookworm bookworm-updates' \
    'Components: main' \
    'Signed-By: /usr/share/keyrings/debian-archive-keyring.gpg' \
    '' \
    'Types: deb' \
    'URIs: https://mirror.metanet.ch/debian-security' \
    'Suites: bookworm-security' \
    'Components: main' \
    'Signed-By: /usr/share/keyrings/debian-archive-keyring.gpg' \
    > /etc/apt/sources.list.d/debian.sources

COPY docker/packages/imagick-3.8.1.tgz /tmp/imagick-3.8.1.tgz

RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends \
    libfreetype6-dev \
    libicu-dev \
    libjpeg62-turbo-dev \
    libmagickwand-dev \
    libonig-dev \
    libpango1.0-dev \
    libharfbuzz-dev \
    libfribidi-dev \
    fontconfig \
    fonts-liberation2 \
    fonts-noto-core \
    imagemagick \
    libpng-dev \
    libzip-dev; \
    fc-cache -f; \
    tar -xzf /tmp/imagick-3.8.1.tgz -C /tmp; \
    cd /tmp/imagick-3.8.1; \
    phpize; \
    ./configure; \
    make -j"$(nproc)"; \
    make install; \
    docker-php-ext-enable imagick; \
    docker-php-ext-configure gd --with-freetype --with-jpeg; \
    docker-php-ext-install -j"$(nproc)" \
    bcmath \
    exif \
    gd \
    intl \
    mbstring \
    pdo_mysql \
    zip; \
    rm -rf /tmp/imagick-3.8.1 /tmp/imagick-3.8.1.tgz; \
    rm -rf /var/lib/apt/lists/*

COPY docker/php/production.ini /usr/local/etc/php/conf.d/zz-production.ini
COPY docker/php/www-production.conf /usr/local/etc/php-fpm.d/zz-production.conf

FROM php-base AS vendor

WORKDIR /var/www/html

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY . .

RUN composer install \
    --no-dev \
    --no-interaction \
    --no-progress \
    --prefer-dist \
    --optimize-autoloader

FROM node:22-bookworm-slim AS assets

WORKDIR /var/www/html

COPY package.json package-lock.json ./
RUN npm ci --ignore-scripts

COPY resources ./resources
COPY vite.config.js ./
COPY public ./public

RUN npm run build

FROM php-base AS app

WORKDIR /var/www/html

COPY --from=vendor /var/www/html /var/www/html
COPY --from=assets /var/www/html/public/build /var/www/html/public/build

RUN set -eux; \
    mkdir -p \
    storage/app/private \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/testing \
    storage/framework/views \
    storage/logs \
    bootstrap/cache; \
    if [ ! -e public/storage ]; then ln -s ../storage/app/public public/storage; fi; \
    chown -R www-data:www-data storage bootstrap/cache; \
    chmod -R u+rwX,go+rX storage; \
    chmod -R ug+rwX bootstrap/cache

EXPOSE 9000

CMD ["php-fpm"]

FROM nginx:stable-alpine AS nginx

WORKDIR /var/www/html

RUN addgroup -g 33 -S php-fpm && addgroup nginx php-fpm

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY public/ /var/www/html/public/
COPY --from=assets /var/www/html/public/build/ /var/www/html/public/build/

RUN rm -rf /var/www/html/public/storage
