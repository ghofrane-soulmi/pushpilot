#!/usr/bin/env bash
#
# Pushpilot installer: one command on a Linux server with Docker.
#
#   ./install.sh pushpilot.example.com     HTTPS with a Let's Encrypt certificate
#   ./install.sh localhost                 try it locally over http://localhost
#
# Creates .env with fresh secrets (never overwrites an existing one), builds
# the image, starts every service, runs the migrations and prints the URL of
# the first-run setup screen.

set -euo pipefail

COMPOSE_FILE="docker-compose.prod.yml"

info() { printf '\033[1;34m==>\033[0m %s\n' "$*"; }
fail() { printf '\033[1;31mError:\033[0m %s\n' "$*" >&2; exit 1; }

cd "$(dirname "$0")"

domain="${1:-}"
[ -n "$domain" ] || fail "Usage: ./install.sh <domain>   (for example: ./install.sh pushpilot.example.com, or localhost)"
[[ "$domain" =~ ^[A-Za-z0-9]([A-Za-z0-9.-]{0,251}[A-Za-z0-9])?$ ]] || fail "\"$domain\" is not a valid domain name."

command -v docker >/dev/null 2>&1 || fail "Docker is not installed. See https://docs.docker.com/engine/install/"
docker compose version >/dev/null 2>&1 || fail "Docker Compose v2 is required (the \"docker compose\" command)."
docker info >/dev/null 2>&1 || fail "Cannot talk to Docker. Is the daemon running, and is this user allowed to use it?"
command -v openssl >/dev/null 2>&1 || fail "openssl is required to generate secrets."

random() { openssl rand -hex "$1"; }

if [ "$domain" = "localhost" ]; then
    url="http://localhost"
    server_name=":80"
    reverb_scheme="http"
    reverb_port="80"
    secure_cookies="false"
else
    url="https://$domain"
    server_name="$domain"
    reverb_scheme="https"
    reverb_port="443"
    secure_cookies="true"
fi

if [ -f .env ]; then
    info "Keeping the existing .env (secrets and APP_KEY are not regenerated)."
else
    info "Creating .env with fresh secrets"
    app_key="base64:$(openssl rand -base64 32)"
    db_password="$(random 24)"
    reverb_key="$(random 16)"
    reverb_secret="$(random 32)"

    sed \
        -e "s|^APP_ENV=.*|APP_ENV=production|" \
        -e "s|^APP_KEY=.*|APP_KEY=${app_key}|" \
        -e "s|^APP_DEBUG=.*|APP_DEBUG=false|" \
        -e "s|^APP_URL=.*|APP_URL=${url}|" \
        -e "s|^LOG_LEVEL=.*|LOG_LEVEL=warning|" \
        -e "s|^DB_PASSWORD=.*|DB_PASSWORD=${db_password}|" \
        -e "s|^REVERB_APP_KEY=.*|REVERB_APP_KEY=${reverb_key}|" \
        -e "s|^REVERB_APP_SECRET=.*|REVERB_APP_SECRET=${reverb_secret}|" \
        -e "s|^VITE_REVERB_HOST=.*|VITE_REVERB_HOST=${domain}|" \
        -e "s|^VITE_REVERB_PORT=.*|VITE_REVERB_PORT=${reverb_port}|" \
        -e "s|^VITE_REVERB_SCHEME=.*|VITE_REVERB_SCHEME=${reverb_scheme}|" \
        .env.example > .env

    {
        echo ""
        echo "# Production (written by install.sh)"
        echo "PUSHPILOT_DOMAIN=${domain}"
        echo "PUSHPILOT_SERVER_NAME=${server_name}"
        echo "SESSION_SECURE_COOKIE=${secure_cookies}"
    } >> .env

    chmod 600 .env
fi

info "Building the image and starting Pushpilot (the first build takes a few minutes)"
docker compose -f "$COMPOSE_FILE" up -d --build --wait

info "Running database migrations"
docker compose -f "$COMPOSE_FILE" exec -T app php artisan migrate --force
docker compose -f "$COMPOSE_FILE" exec -T app php artisan optimize

info "Pushpilot is running."
echo
echo "  Open ${url}/setup to create the owner account."
echo
echo "  Keep .env safe and backed up: its APP_KEY decrypts every stored SSH key and secret."
