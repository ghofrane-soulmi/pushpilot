# FAQ

### Does Pushpilot install PHP, Nginx or a database on my server?
No. It checks what is installed and tells you what is missing, with the
command to fix it. See [Preparing a server](server-setup.md).

### How is a deployment zero-downtime?
The new release is cloned and built in its own directory while the site keeps
running on the current one. Only when every step has passed does Pushpilot
create a new `current` symlink and rename it over the old one. A rename is
atomic, so each request sees the old release or the new one, never a
half-built one. The test suite checks this with 600 requests during two
deployments: all 600 must answer 200.

### What happens when a step fails?
Before the switch, the new release directory is deleted and the live site is
untouched. After the switch (for example the PHP-FPM reload), the deployment
succeeds with a warning. A failed health check rolls back automatically if you
enabled that option.

### Does rolling back undo database migrations?
No. A rollback switches code only. Write migrations that the previous release
can still run against, or roll forward with a fix.

### Where are my secrets stored?
SSH private keys, deploy keys, webhook secrets, notification webhook URLs and
`.env` contents are encrypted in the database with your `APP_KEY`. They are
never sent back to the browser, never written to the activity log, and `.env`
values are masked in deployment logs. Back up `.env`: without its `APP_KEY`
the stored secrets cannot be decrypted.

### Why can't I see my `.env` values after saving them?
On purpose: the editor is write-only. You see variable names; to change a
value, set it again.

### I lost the webhook secret.
Generate a new one on the project page and paste it into GitHub's webhook
settings. The old one stops working immediately.

### The connection test says "Authentication failed".
The server does not have Pushpilot's public key for that user yet. Run the
command shown on the server page as the SSH user, then test again.

### Can Pushpilot deploy something other than Laravel?
Not in v1.0. The pipeline is a list of small steps, so other frameworks can be
added later as "recipes".

### Discord or Slack notifications do not arrive.
Use **Send test** on the project's Notifications tab: it shows the HTTP status
the service answered. Pushpilot only accepts official
`https://discord.com/api/webhooks/…` and `https://hooks.slack.com/services/…`
addresses.
