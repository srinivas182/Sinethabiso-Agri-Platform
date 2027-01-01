#!/bin/sh
# Starts one part of the platform: web, worker, clock, or any artisan command.
set -e
cd /app
php artisan config:cache >/dev/null
php artisan route:cache >/dev/null
php artisan view:cache >/dev/null
case "$1" in
	web) exec frankenphp run --config /etc/frankenphp/Caddyfile ;;
	worker) exec php artisan queue:work --tries=3 --backoff=10,60,300 --max-time=3600 --max-jobs=1000 ;;
	clock) exec php artisan schedule:work ;;
	*) exec php artisan "$@" ;;
esac
