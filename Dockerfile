# =============================================================================
#  Laravel API + queue worker para Render (plan gratuito)
#  Un solo contenedor con: nginx + php-fpm + queue:work (+ scheduler opcional)
#  Copia este archivo en la RAÍZ de tu proyecto Laravel.
# =============================================================================

# ---------- Etapa 1: dependencias de Composer ----------
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist \
    --no-interaction --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-scripts

# ---------- Etapa 2: imagen final ----------
FROM php:8.4-fpm-bookworm

RUN apt-get update \
 && apt-get install -y --no-install-recommends \
        nginx supervisor gettext-base \
        libpq-dev libicu-dev libzip-dev unzip \
        libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev \
 && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
 && docker-php-ext-install pdo_pgsql pgsql bcmath intl zip opcache pcntl gd \
 && apt-get clean && rm -rf /var/lib/apt/lists/* \
 && rm -f /etc/nginx/sites-enabled/default

COPY docker/php.ini            /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php-fpm.conf       /usr/local/etc/php-fpm.d/zz-app.conf
COPY docker/nginx.conf.template /etc/nginx/templates/app.conf.template
COPY docker/supervisord.conf   /etc/supervisor/app.conf
COPY docker/start.sh           /usr/local/bin/start.sh
RUN chmod +x /usr/local/bin/start.sh

WORKDIR /var/www/html
COPY --from=vendor /app /var/www/html

RUN php artisan package:discover --ansi \
 && mkdir -p storage/framework/cache/data storage/framework/sessions \
             storage/framework/views storage/logs bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache

# Valores por defecto (se pueden cambiar en las variables de entorno de Render)
ENV PORT=10000 \
    QUEUE_TIMEOUT=300 \
    RUN_SCHEDULER=false \
    RUN_MIGRATIONS=true \
    LOG_CHANNEL=stderr

EXPOSE 10000
CMD ["/usr/local/bin/start.sh"]
