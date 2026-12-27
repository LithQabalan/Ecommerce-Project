FROM php:8.2-cli

# تثبيت حزم النظام المطلوبة لـ PHP 8.2 مع دعم الـ Zip وفك الضغط
RUN apt-get update \
    && apt-get install -y --no-install-recommends libonig-dev libzip-dev unzip \
    && docker-php-ext-install mbstring pdo_mysql sockets zip \
    && rm -rf /var/lib/apt/lists/*

# نسخ الـ Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# نسخ ملفات الاعتمادية أولاً لتحسين الكاش
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader

# نسخ باقي ملفات المشروع
COPY . .

# تحسين Autoload وإعداد مجلدات التخزين
RUN composer dump-autoload --no-dev --optimize \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache

USER www-data

EXPOSE 8001

CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8001"]
