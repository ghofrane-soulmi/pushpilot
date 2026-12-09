# Pushpilot

**Self-hosted, zero-downtime deployments for Laravel apps on your own VPS.**
Push to GitHub, Pushpilot ships it. Roll back in one click.

[![CI](https://github.com/ghofrane-soulmi/pushpilot/actions/workflows/ci.yml/badge.svg)](https://github.com/ghofrane-soulmi/pushpilot/actions/workflows/ci.yml)

## Features

- **Servers over SSH.** Add any Ubuntu VPS; Pushpilot generates its SSH key, tests the
  connection and checks that Git, PHP, Composer, Node and PHP-FPM are installed.
- **Zero-downtime deployments.** Each release is built in its own directory; `current`
  switches atomically only when every step has passed. Verified in CI: 600 requests during
  two deployments, 600 × HTTP 200.
- **Deploy on `git push`** through a GitHub webhook verified with HMAC SHA-256, or with
  **Deploy now**.
- **Live logs** in the browser over WebSockets, with secrets masked.
- **One-click rollback** to any kept release, in under 5 seconds.
- **Health check** after each deployment, with **automatic rollback** on failure.
- **Notifications** to Discord, Slack and email.
- **Secrets stay secret.** SSH keys, deploy keys, webhook secrets and `.env` contents are
  encrypted at rest and never sent back to the browser; the `.env` editor is write-only.
- **Dashboard** with a live feed and an **activity log** of who did what.

## Install

On a Linux server with Docker and a domain pointing at it:

```bash
git clone https://github.com/ghofrane-soulmi/pushpilot.git && cd pushpilot
./install.sh pushpilot.example.com
```

The installer creates `.env` with fresh secrets, builds the image, starts every service
(app with automatic HTTPS, queue worker, WebSockets, scheduler, PostgreSQL, Redis) and runs
the migrations. Open `https://pushpilot.example.com/setup` to create the owner account, then
[prepare your servers](docs/server-setup.md).

To try it on your own machine: `./install.sh localhost`, then open <http://localhost/setup>.

For a free public demo without a VPS, see [Deploy on Render with Aiven PostgreSQL](docs/deploy-render.md)
(the free plans sleep when idle, so use a VPS for real work).

> Back up `.env`. Its `APP_KEY` decrypts every SSH key and secret Pushpilot stores.

Update later with `git pull && docker compose -f docker-compose.prod.yml up -d --build`,
followed by `docker compose -f docker-compose.prod.yml exec app php artisan migrate --force`.

## Stack

Laravel 12 · Vue 3 + TypeScript + Inertia · Tailwind CSS · Laravel Reverb · Redis + Horizon ·
PostgreSQL · phpseclib · Pest · Docker Compose · FrankenPHP

## Local development

PHP, queues, websockets and databases run in Docker. Vite runs on your machine.

### Prerequisites

- [Docker Desktop](https://www.docker.com/products/docker-desktop/) (WSL 2 backend on Windows)
- PHP 8.3+ with `pdo_pgsql`, `intl`, `zip` and Composer 2 (for tooling: Pint, Larastan, Pest)
- Node.js 22+

### First run

```bash
git clone <repo-url> pushpilot && cd pushpilot
composer setup
```

`composer setup` installs PHP and npm dependencies, creates `.env` (with a fresh `APP_KEY`)
if it does not exist, builds and starts the containers, runs the migrations and builds the
assets. Then start Vite and open the app:

```bash
composer dev            # docker compose up + npm run dev
```

Open <http://localhost:8000>: the first-run screen asks you to create the owner account.
It disappears once that account exists.

> **Keep `APP_KEY` safe.** Server keys, deploy keys and `.env` contents are encrypted with it;
> regenerating it makes them unreadable.

### Everyday commands

| Task | Composer | Make (macOS/Linux/WSL) |
|---|---|---|
| Start the stack | `composer up` | `make up` |
| Stop the stack | `composer down` | `make down` |
| Start stack + Vite | `composer dev` | `make dev` |
| Style, static analysis, tests | `composer test` | `make test` |
| Fix code style | `composer lint` | `make lint` |

Artisan commands that need the database or Redis run inside the container:

```bash
docker compose exec app php artisan migrate
docker compose exec app php artisan tinker
```

### Services

| Service | Purpose | From your machine |
|---|---|---|
| `app` | Laravel (PHP 8.4, `artisan serve`) | <http://localhost:8000> |
| `worker` | Horizon queue worker | dashboard at <http://localhost:8000/horizon> (owner only) |
| `reverb` | WebSocket server | `ws://localhost:8080` |
| `postgres` | PostgreSQL 18 | `localhost:5432` (`pushpilot` / `secret`) |
| `redis` | Redis 8 | `localhost:6379` |
| `target` | Fake VPS to deploy to | SSH `localhost:2222`, HTTP <http://localhost:8081> |

Ports can be changed in `.env` (`APP_PORT`, `REVERB_EXPOSED_PORT`, `DB_EXPOSED_PORT`,
`REDIS_EXPOSED_PORT`, `TARGET_SSH_PORT`, `TARGET_HTTP_PORT`).

### The `target` server

`target` is an Ubuntu 24.04 container that behaves like a freshly prepared VPS: OpenSSH
(key login only), PHP 8.3-FPM, Composer, Node 20, Nginx serving `/var/www/app/current/public`,
and a `deployer` user. Pushpilot reaches it as `target:22`.

`deployer` may run exactly one command with sudo, the same line you will add on a real server:

```
deployer ALL=(root) NOPASSWD: /usr/bin/systemctl reload php8.3-fpm
```

To authorize a key Pushpilot generated, append its public key to the deployer's
`authorized_keys`:

```bash
docker compose exec target sh -c 'echo "ssh-ed25519 AAAA... pushpilot" >> /home/deployer/.ssh/authorized_keys'
```

### Quality gates

Run before opening a pull request (CI runs the same checks):

```bash
./vendor/bin/pint --test
./vendor/bin/phpstan analyse
php artisan test
npm run lint && npm run typecheck && npm run build
```

Tests use in-memory SQLite locally and PostgreSQL in CI. To run them against PostgreSQL
like CI does:

```bash
docker compose exec postgres createdb -U pushpilot pushpilot_test
docker compose exec -e DB_CONNECTION=pgsql -e DB_HOST=postgres -e DB_DATABASE=pushpilot_test app php artisan test
```

Real SSH tests run the `PhpseclibSshClient` against the `target` container (they authorize a
throw-away key, then remove it). They are skipped unless enabled:

```bash
docker compose up -d target
SSH_INTEGRATION=1 php artisan test --group=integration
```

### Windows notes

- Horizon needs the `pcntl`/`posix` extensions, which do not exist on Windows. `composer.json`
  declares them as platform packages so Composer installs on Windows; Horizon itself only runs
  in the Linux `worker` container.
- If another PostgreSQL (for example Laragon's) already listens on port 5432, set
  `DB_EXPOSED_PORT=5433` in `.env`. Containers are not affected.
- For faster file access, keep the project outside OneDrive-synced folders, or inside the
  WSL 2 file system.

## Documentation

- [Preparing a server](docs/server-setup.md): deploy user, the sudoers line, Nginx
- [Deploy on Render (free demo)](docs/deploy-render.md)
- [FAQ](docs/faq.md)
- [Contributing](CONTRIBUTING.md)
- [Specification (cahier des charges)](docs/cahier-des-charges.md)
- [Architecture decision records](docs/adr/)

## License

[MIT](LICENSE) © Ghofrane Soulmi
