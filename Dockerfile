# Pushpilot production image (built by install.sh on the server).
# One image runs the web app (FrankenPHP), the queue worker (Horizon),
# Reverb (live logs) and the scheduler, with different commands.

# --- Build: PHP dependencies and front-end assets ---------------------------
FROM dunglas/frankenphp:1-php8.4-bookworm AS build

RUN install-php-extensions bcmath intl pcntl pdo_pgsql pgsql posix redis sockets zip \
    && apt-get update && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY --from=node:22-bookworm-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-bookworm-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --prefer-dist --optimize-autoloader

COPY package.json package-lock.json .npmrc ./
RUN npm ci --no-audit --no-fund

COPY . .

# The browser's Reverb address is compiled into the assets.
ARG VITE_APP_NAME=Pushpilot
ARG VITE_REVERB_APP_KEY
ARG VITE_REVERB_HOST
ARG VITE_REVERB_PORT=443
ARG VITE_REVERB_SCHEME=https

RUN cp .env.example .env \
    && php artisan key:generate --force \
    && composer dump-autoload --no-dev --optimize --classmap-authoritative \
    && php artisan wayfinder:generate --with-form --no-interaction \
    && npm run build \
    && rm -rf node_modules .env

# --- Runtime -------------------------------------------------------------------
FROM dunglas/frankenphp:1-php8.4-bookworm

RUN install-php-extensions bcmath intl opcache pcntl pdo_pgsql pgsql posix redis sockets zip

COPY docker/production/php.ini /usr/local/etc/php/conf.d/zz-pushpilot.ini
COPY docker/production/Caddyfile /etc/frankenphp/Caddyfile

WORKDIR /app
COPY --from=build --chown=www-data:www-data /app /app

# Run unprivileged and give Caddy its certificate storage. Binding 80/443 as a
# non-root user needs a file capability on the binary: docker-compose.prod.yml
# (the VPS install) builds with BIND_PRIVILEGED_PORTS=true. By default the
# capability is removed, because platforms that listen on a high port refuse
# binaries that carry one (Render: "exec: frankenphp: Operation not permitted").
ARG BIND_PRIVILEGED_PORTS=false
RUN if [ "$BIND_PRIVILEGED_PORTS" = "true" ]; then \
        setcap CAP_NET_BIND_SERVICE=+eip /usr/local/bin/frankenphp; \
    else \
        setcap -r /usr/local/bin/frankenphp 2>/dev/null || true; \
        if getcap /usr/local/bin/frankenphp | grep -q cap_; then exit 1; fi; \
    fi \
    && mkdir -p /data/caddy /config/caddy \
    && chown -R www-data:www-data /data /config

USER www-data

EXPOSE 80 443

CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
