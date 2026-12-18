#!/bin/sh
# This script starts the API in its container.
# A bad secret or a failed migration stops it before PHP-FPM.
set -e
cd /app
if [ ! -f vendor/autoload.php ]; then
    echo "No vendor/ yet. Installing from composer.lock."
    composer install --no-interaction --no-progress
fi
php bin/check-settings.php
php bin/migrate.php
echo "Starting PHP-FPM."
exec php-fpm
