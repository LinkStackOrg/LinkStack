FROM composer:2 AS vendor
WORKDIR /app
COPY . .
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --ignore-platform-reqs --optimize-autoloader

FROM php:8.3-apache
RUN apt-get update \
 && apt-get install -y --no-install-recommends curl libfreetype6-dev libicu-dev libjpeg62-turbo-dev libpng-dev libzip-dev \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-install -j"$(nproc)" bcmath exif gd intl pdo_mysql zip \
 && rm -rf /var/lib/apt/lists/* \
 && a2enmod rewrite \
 && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/apache.conf /etc/apache2/conf-enabled/linkstack.conf
COPY docker/entrypoint.sh /usr/local/bin/linkstack-entrypoint

WORKDIR /var/www/html
COPY --from=vendor --chown=www-data:www-data /app ./
# The base image makes this folder world-writable and sticky; hosts with fs.protected_symlinks=1 (most of
# them) then refuse to follow the links that entrypoint.sh creates here, so make it a normal folder.
RUN chmod +x /usr/local/bin/linkstack-entrypoint \
 && cp themes/discret/extra/custom-assets/icon.png assets/linkstack/images/favicon.png \
 && php artisan package:discover \
 && chown -R www-data:www-data . \
 && chmod 755 . \
 && mkdir /data && chown www-data:www-data /data

# Everything that must survive a redeploy lives here: mount a volume on it
ENV DB_CONNECTION=sqlite DB_DATABASE=/data/database.sqlite
VOLUME /data
EXPOSE 80
HEALTHCHECK --interval=30s --timeout=5s --start-period=40s CMD curl -fsS -o /dev/null http://127.0.0.1/ || exit 1
ENTRYPOINT ["linkstack-entrypoint"]
CMD ["apache2-foreground"]
