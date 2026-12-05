# Contributing to Pushpilot

Thanks for helping! Bug reports, fixes and improvements are welcome.

## Set up

Follow **Local development** in the [README](README.md). In short:

```bash
composer setup     # dependencies, .env, containers, migrations, assets
composer dev       # containers + Vite
```

## Before opening a pull request

Run the same checks as CI:

```bash
./vendor/bin/pint --test
./vendor/bin/phpstan analyse
php artisan test
npm run lint && npm run typecheck && npm run build
```

Changes to SSH, the pipeline or rollbacks should also pass the real-server tests
against the `target` container:

```bash
docker compose up -d target
SSH_INTEGRATION=1 php artisan test --group=integration
```

## How the code is organised

- `app/Domain/<Context>/`: Servers, Projects, Deployments, Releases,
  Notifications, Activity. Business logic lives in small **Actions**.
- Controllers stay thin: validate with a Form Request, authorize with a Policy,
  call an Action, return a page or a redirect.
- Each deployment step is its own class implementing `DeploymentStep`.
- All SSH goes through `App\Support\Ssh\SshClient`; tests use `FakeSshClient`.
- Vue pages live in `resources/js/pages`, shared components in
  `resources/js/components`, written with `<script setup lang="ts">`.

## Security rules

- Every value placed in a remote shell command goes through `Shell::quote()`
  (POSIX quoting; `escapeshellarg()` depends on the OS Pushpilot runs on) or a
  validated allowlist.
- Secrets use encrypted casts and are never logged, broadcast or sent to the
  browser after creation. Deployment output is masked.
- Webhooks are verified with HMAC SHA-256 before anything else.
- Never put realistic-looking credentials in tests; GitHub push protection
  blocks them. Assemble fake values from parts.

## Commits

Small commits in [Conventional Commits](https://www.conventionalcommits.org/)
style: `feat:`, `fix:`, `test:`, `docs:`, `chore:`, `ci:`.

## Reporting a security issue

Please do not open a public issue. Contact the maintainer privately through
GitHub.
