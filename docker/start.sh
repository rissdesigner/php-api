#!/usr/bin/env bash
# Arranque del contenedor en Render
set -e
cd /var/www/html

# nginx escucha en el puerto que asigna Render ($PORT, por defecto 10000)
envsubst '${PORT}' < /etc/nginx/templates/app.conf.template > /etc/nginx/conf.d/app.conf

# Cachés de Laravel con las variables de entorno actuales
php artisan config:cache
php artisan route:cache || echo "AVISO: route:cache falló (¿rutas con closures?). Se continúa sin caché de rutas."
php artisan view:cache  || true

# Migraciones (Neon puede tardar unos segundos en despertar: se reintenta)
if [ "${RUN_MIGRATIONS}" = "true" ]; then
    for intento in 1 2 3 4 5; do
        php artisan migrate --force && break
        echo "migrate falló (intento $intento), reintentando en 5 s..."
        sleep 5
    done
fi

chown -R www-data:www-data storage bootstrap/cache

exec /usr/bin/supervisord -n -c /etc/supervisor/app.conf
