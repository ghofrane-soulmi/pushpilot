#!/bin/sh
#
# All-in-one start for hosts that give one container and no background
# workers (Render's free plan): the web server, Horizon, Reverb and the
# scheduler run side by side. The Docker Compose install does not use this.

set -eu
cd /app

php artisan migrate --force
php artisan optimize

# Restart a background process if it stops, so one crash doesn't silently
# turn off deployments or live logs.
keep_running() {
    while true; do
        "$@" || true
        echo "[start] \"$*\" stopped; restarting in 5 seconds" >&2
        sleep 5
    done
}

keep_running php artisan horizon &
keep_running php artisan reverb:start --host=127.0.0.1 --port=8080 &
keep_running php artisan schedule:work &

exec frankenphp run --config /etc/frankenphp/Caddyfile
