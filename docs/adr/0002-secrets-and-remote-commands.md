# ADR 0002: Secrets and remote commands

- **Status:** accepted
- **Date:** 2026-12-05
- **Milestones:** 2 to 6

## Context

Pushpilot holds the keys to its users' servers and repositories and builds shell
commands that run on those servers. The specification requires that secrets are
never logged or sent to the browser after creation (9.1) and that no user input
is ever concatenated raw into a command (8.3).

## Decisions

### POSIX quoting with `Shell::quote()`, not `escapeshellarg()`

`escapeshellarg()` quotes for the platform PHP runs on. On Windows it produces
cmd.exe quoting, which is wrong and unsafe for the POSIX shell on the target
server. Every value placed in a remote command goes through `Shell::quote()`,
which always single-quotes for POSIX shells, and is validated first against a
strict allowlist (host, branch, repository URL, paths, service names). Fixed
commands carry no user input at all. `.env` contents travel base64-encoded.

### Write-only `.env` editor

The browser receives variable names only. Values can be set, replaced or
removed, never read back. Deployment logs mask every `.env` value, the deploy
key and the webhook secret. The activity log records variable names only.

### Webhook secret shown once

A webhook secret is generated on request and shown once, on the next page view
only (a flashed value). Generating a new one invalidates the old one. Requests
are verified with HMAC SHA-256 (`X-Hub-Signature-256`) and a constant-time
comparison before anything else is read.

### Deploy key on the server

The server runs `git clone`, so the project's read-only deploy key is written
to `~/.ssh/pushpilot_<slug>` (mode 600) by Initialize, and git uses it through
`GIT_SSH_COMMAND` with `IdentitiesOnly=yes`.

### Notification targets allowlisted

Discord and Slack webhook URLs must use the services' official hosts, so a
channel cannot make Pushpilot call arbitrary or internal addresses (SSRF).
They are encrypted at rest, shown masked, and notification errors never
include the URL, which is itself a credential.

## Consequences

- Users cannot recover a lost `.env` value or webhook secret from Pushpilot;
  they set or generate it again.
- Adding a notification service means adding its host pattern to `ChannelType`.
