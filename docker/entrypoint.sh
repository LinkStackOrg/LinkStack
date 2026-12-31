#!/bin/sh
set -e
cd /var/www/html

as_web() { su -s /bin/sh www-data -c "$1"; }

chown www-data:www-data /data

# First start: move the changeable files into the volume. Every start: link to them.
# Settings come from docker/linkstack.env because Dokploy can replace the repository's .env at build
# time. A settings file without DB_CONNECTION is left over from that, so it is replaced.
grep -q '^DB_CONNECTION=' /data/.env 2>/dev/null || cp docker/linkstack.env /data/.env
[ -f /data/advanced-config.php ] || cp storage/templates/advanced-config.php /data/advanced-config.php
[ -d /data/img ] || cp -R assets/img /data/img
rm -rf assets/img
ln -sfn /data/img assets/img
ln -sfn /data/.env .env
ln -sfn /data/advanced-config.php config/advanced-config.php
chown -h www-data:www-data assets/img .env config/advanced-config.php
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
