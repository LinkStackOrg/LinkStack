#!/bin/sh
set -e
cd /var/www/html

as_web() { su -s /bin/sh www-data -c "$1"; }

chown www-data:www-data /data

# First start: move the changeable files into the volume. Every start: link to them.
[ -f /data/.env ] || cp .env /data/.env
[ -f /data/advanced-config.php ] || cp storage/templates/advanced-config.php /data/advanced-config.php
[ -d /data/img ] || cp -R assets/img /data/img
rm -rf assets/img
ln -sfn /data/img assets/img
ln -sfn /data/.env .env
ln -sfn /data/advanced-config.php config/advanced-config.php
chown -R www-data:www-data /data

# The installer resets the default links, so it only runs once. Later starts keep admin panel edits.
if [ ! -f /data/.installed ]; then
    as_web "php artisan discret:install"
    touch /data/.installed
else
    as_web "php artisan migrate --force"
    rm -f INSTALLING INSTALLERLOCK
    touch storage/app/ISINSTALLED
fi

exec docker-php-entrypoint "$@"
