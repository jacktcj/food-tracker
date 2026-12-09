# Production image (used by Render). docker-compose.yml reuses it for local
# development, mounting your folder over /app and running `php artisan serve`.
FROM php:8.4-apache

# PHP's MySQL driver, Composer, and the CA bundle at /etc/ssl/cert.pem
# (TiDB Cloud requires TLS; MYSQL_ATTR_SSL_CA points here).
RUN apt-get update \
 && apt-get install -y --no-install-recommends git unzip \
 && rm -rf /var/lib/apt/lists/* \
 && docker-php-ext-install pdo_mysql \
 && ln -sf /etc/ssl/certs/ca-certificates.crt /etc/ssl/cert.pem
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Apache serves Laravel's public/ folder on $PORT (Render sets it; 80 otherwise).
ENV PORT=80 \
    APACHE_DOCUMENT_ROOT=/app/public
RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
 && sed -i 's/^Listen 80$/Listen ${PORT}/' /etc/apache2/ports.conf \
 && sed -i 's/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/' /etc/apache2/sites-available/000-default.conf \
 && printf '%s\n' 'ServerName localhost' \
        '<Directory ${APACHE_DOCUMENT_ROOT}>' \
        '    AllowOverride All' \
        '    Require all granted' \
        '</Directory>' > /etc/apache2/conf-available/laravel.conf \
 && a2enconf laravel \
 && a2enmod rewrite

WORKDIR /app

# Install PHP packages first so this layer is cached between code changes.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

COPY . .
RUN composer dump-autoload --optimize --no-dev \
 && php artisan package:discover --ansi \
 && mkdir -p storage/logs storage/framework/cache/data storage/framework/sessions storage/framework/views bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache

CMD ["sh", "docker/start.sh"]
