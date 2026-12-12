#!/bin/sh
# Roles: "serve" (nginx + php-fpm), "worker" (queue:work), "scheduler"
# (schedule:work); any other command runs as www-data (e.g. "php artisan migrate --force").
set -e
cd /var/www/html

# The storage volume starts empty: create the tree the app expects.
mkdir -p storage/app/private storage/framework/cache/data storage/framework/sessions \
         storage/framework/views storage/framework/dompdf storage/logs
chown -R www-data:www-data storage bootstrap/cache

as_www() { setpriv --reuid=www-data --regid=www-data --init-groups "$@"; }

case "$1" in
  serve)
    as_www php artisan optimize
    exec /usr/bin/supervisord -n -c /etc/supervisor/conf.d/equilibra.conf
    ;;
  worker)
    as_www php artisan config:cache
    # --timeout below DB_QUEUE_RETRY_AFTER (jobs run up to 900 s).
    exec setpriv --reuid=www-data --regid=www-data --init-groups \
      php artisan queue:work database --queue="${EQUILIBRA_EXTRACTION_QUEUE:-default}" \
      --sleep=3 --tries=1 --timeout=930 --max-time=3600 --memory=512
    ;;
  scheduler)
    as_www php artisan config:cache
    exec setpriv --reuid=www-data --regid=www-data --init-groups php artisan schedule:work
    ;;
  *)
    exec setpriv --reuid=www-data --regid=www-data --init-groups "$@"
    ;;
esac
