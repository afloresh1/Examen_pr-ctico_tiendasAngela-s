#!/bin/sh
set -eu
if [ "$1" = "apache2-foreground" ]; then
  : "${APP_KEY:?Configura APP_KEY en .env}"
  mkdir -p storage/app/public/media
  chown www-data:www-data storage/app/public/media
  su -s /bin/sh www-data -c 'php artisan migrate --force'
fi
exec docker-php-entrypoint "$@"
