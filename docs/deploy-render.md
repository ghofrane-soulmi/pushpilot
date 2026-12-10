# Deploy on Render (free) with Aiven PostgreSQL (free)

A free way to run a public Pushpilot demo. For a real, always-on install, use
`./install.sh` on a VPS instead (see the README).

## What runs where

| Part | Where |
|---|---|
| Web app, Horizon, Reverb, scheduler | One Render free web service (`docker/render/start.sh`) |
| Redis (queues, cache, sessions) | Render Key Value, free |
| PostgreSQL | Aiven, free tier |

Live logs go through the same address: Caddy forwards `/app` and `/apps` to
Reverb inside the container.

## 1. Aiven: create the database

1. **Create service** → **PostgreSQL** → plan **Free** → a region in Europe → **Create**.
2. Wait until the service shows **Running** (about 5 minutes).
3. Note the **Host**, **Port** and **Password**. The user is `avnadmin`.
4. Create a database for Pushpilot: open the service → **Databases** →
   **Create database** → name it `pushpilot` (the name `render.yaml` sets in
   `DB_DATABASE`).

Aiven allows only one free service. If another app already uses it, keep
Pushpilot in its own `pushpilot` database as above: sharing `defaultdb` would
mix both apps' tables (users, migrations, jobs) and break them. If Pushpilot is
the only app on the service, you can use `defaultdb` instead by changing
`DB_DATABASE` in `render.yaml`. Apps on the same service share its 1 GB of
storage and its 20 connections.

## 2. Generate an application key

```bash
php artisan key:generate --show
```

Keep it private: it decrypts every SSH key and secret Pushpilot stores.

## 3. Render: create the Blueprint

1. **New** → **Blueprint** → choose the repository, branch `main`.
2. Fill in the values Render asks for:

| Variable | Value |
|---|---|
| `APP_KEY` | the key from step 2 |
| `DB_HOST`, `DB_PORT`, `DB_PASSWORD` | from Aiven (`DB_DATABASE` is already `pushpilot`) |
| `APP_URL` | `https://pushpilot.onrender.com` (adjust in step 4 if Render picks another name) |
| `VITE_REVERB_HOST` | the same host, without `https://` |

3. **Deploy Blueprint** and follow the logs (the first build takes 5–10 minutes).
   Migrations run automatically when the container starts.

## 4. After the first deploy

1. Check the real address at the top of the service page. If it differs from
   `APP_URL`, update `APP_URL` and `VITE_REVERB_HOST`, then
   **Manual Deploy** → **Clear build cache & deploy**: the browser's Reverb
   address is compiled into the assets at build time.
2. **Open `/setup` straight away** and create the owner account. Until you do,
   anyone who finds the address could claim the instance.

## Limits of the free plans

- The service sleeps after about 15 minutes without traffic; the next visit
  takes 30–60 seconds. Deployments and scheduled checks only run while it is awake.
- 512 MB of memory: Horizon runs one worker per queue (`HORIZON_*_PROCESSES`).
- No persistent disk: files in `storage/` are lost on restart. SSH keys and
  secrets live in PostgreSQL, so nothing important is lost.
- The free Key Value store is in memory only: a restart drops queued jobs.
- Aiven free: 1 GB and 20 connections, shared by every app on the service; a
  long-idle service is powered off and can be restarted from the Aiven console.

## Troubleshooting

- **Page loads without styles or redirects to `http://`**: `TRUSTED_PROXIES`
  must be `*` (set by the Blueprint) and `APP_URL` must start with `https://`.
- **No live logs**: `VITE_REVERB_HOST` must match the real address; change it,
  then clear the build cache and deploy.
- **Database errors at start**: check `DB_HOST`, `DB_PORT` and `DB_PASSWORD`,
  that the Aiven service is running, and that the `pushpilot` database exists.
