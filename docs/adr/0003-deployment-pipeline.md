# ADR 0003: Deployment pipeline, rollback and live updates

- **Status:** accepted
- **Date:** 2026-12-05
- **Milestones:** 4 to 6

## Decisions

### One class per step, with a failure policy

Each step of spec 8.2 implements `DeploymentStep` and declares what a failure
means: before activation the new release is deleted and `current` never moves;
a failed migration also warns that the database may have changed; after
activation failures become warnings. Steps are unit-tested with `FakeSshClient`
and the whole pipeline runs against a real Ubuntu container in CI.

### Atomic switch

`ln -nfs releases/<name> current.tmp && mv -Tf current.tmp current`: rename(2)
is atomic, and Nginx resolves the symlink per request (`$realpath_root`).
A test sends 600 requests during two deployments and requires 600 × HTTP 200.

### Queue, lock and retries

Deployments run on a dedicated `deployments` queue with its own Horizon
supervisor and a `retry_after` longer than the global timeout. A per-project
`WithoutOverlapping` lock keeps one deployment running per project; a second
one waits. Deploy steps are never retried (`maxExceptions = 1`); a scheduled
check fails deployments abandoned by a crashed worker.

### Rollback is a deployment

A rollback is a deployment of type `rollback` with three steps (verify,
activate, reload). It uses the same queue and lock, gets the same log and live
view, and never deletes the release it switches away from.

### Live updates are best effort

Log lines and status changes are broadcast with Reverb on private channels,
already masked. The database is the source of truth: if Reverb is down, the
deployment carries on after one fast failed attempt and the page falls back to
polling.

## Consequences

- A rollback restores code, not the database.
- Health checks run from Pushpilot, so the health URL must be reachable from
  where Pushpilot runs.
