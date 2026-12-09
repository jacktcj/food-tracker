#!/bin/sh
# Runs when the production container starts. Settings come from environment
# variables (on Render: the service's Environment page), so caching and
# migrations happen here rather than at build time.
set -e

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan migrate --force

chown -R www-data:www-data storage bootstrap/cache
exec apache2-foreground
