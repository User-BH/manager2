# محیط زنده‌ی محلی: همان چیدمان سرور (nginx + PHP-FPM 8.4 + MySQL)، فقط برای آزمون روی کامپیوتر توسعه.
# کد، vendor و public/build از همین پوشه کپی می‌شوند؛ پس پیش از ساخت `npm run build` لازم است.
FROM php:8.4-fpm AS php
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libfreetype6-dev libjpeg62-turbo-dev libpng-dev libwebp-dev libzip-dev libicu-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" gd zip intl bcmath pdo_mysql opcache exif pcntl \
    && rm -rf /var/lib/apt/lists/*
COPY docker/live/php.ini /usr/local/etc/php/conf.d/99-live.ini
WORKDIR /var/www/html
COPY --chown=www-data:www-data . .
RUN mkdir -p storage/app/private storage/logs bootstrap/cache \
        storage/framework/cache/data storage/framework/sessions storage/framework/views \
    && rm -f bootstrap/cache/*.php \
    && chown -R www-data:www-data storage bootstrap/cache

FROM nginx:stable AS web
COPY docker/live/nginx.conf /etc/nginx/conf.d/default.conf
COPY public /var/www/html/public
