#!/bin/sh
set -e

# Ensure database directory and sqlite file exist with correct permissions
mkdir -p /var/www/html/database
touch /var/www/html/database/database.sqlite
chown -R www-data:www-data /var/www/html/database /var/www/html/storage /var/www/html/bootstrap/cache
chmod -R 775 /var/www/html/database /var/www/html/storage /var/www/html/bootstrap/cache

# Generate APP_KEY if not provided
if [ -z "$APP_KEY" ]; then
    php artisan key:generate --force
fi

# Run database migrations and seed default demo accounts
php artisan migrate --force --seed

# If PORT environment variable is set by hosting provider, update Nginx config
if [ -n "$PORT" ]; then
    sed -i "s/listen 8080;/listen $PORT;/g" /etc/nginx/http.d/default.conf
fi

# Start supervisord to run PHP-FPM and Nginx
exec "$@"
