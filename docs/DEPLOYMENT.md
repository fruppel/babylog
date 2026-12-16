# Deployment

Babylog deploys exactly like culivo and ferrum: one FrankenPHP image serving both SPAs and the API,
its own MariaDB container, the host's Caddy in front.

```
browser → Cloudflare → Caddy on fruppel.de (TLS) → 127.0.0.1:8096 → babylog container
                                                      /api/*   → Symfony
                                                      /admin/* → admin SPA
                                                      /*       → app SPA
```

## What CI does

`.github/workflows/deploy.yml` on every push and PR: `Unit tests`, `Functional tests` (MariaDB
11.4), `Docker build` (pushes `ghcr.io/fruppel/babylog:main` and `:<sha>` on main) and
`Production image e2e` (starts the built image against a fresh MariaDB, replays the migrations,
runs `e2e/smoke.spec.ts`). On main, `deploy` then SSHes in and runs
`sudo /usr/local/sbin/deploy-app.sh babylog main` — **only when the repository variable
`DEPLOY_ENABLED` is `true`**, so main stays green until the server is ready.

## First-time setup

The server side is set up by fruppel-server's `scripts/new-frankenphp-app.sh`, the same way as
every other FrankenPHP app there:

1. **fruppel-server**: commit `apps/babylog/docker-compose.prod.yml` (image `ghcr.io/fruppel/babylog`,
   published on `127.0.0.1:8096:80`, a `babylog-database` MariaDB 11.4 on `babylog-internal`), the
   `babylog.fruppel.de` Caddy block, and the `babylog` entries in the backup, restore-drill and
   HTTP-check scripts. The installer refuses to run until those are committed.
2. **DNS**: the `babylog.fruppel.de` record in Cloudflare, proxied.
3. **Install**: `./scripts/new-frankenphp-app.sh babylog 8096 babylog.fruppel.de` from the
   fruppel-server checkout. It creates `/srv/www/babylog/.env.local` and `/etc/babylog/db.env` with
   generated secrets, installs the compose file and Caddy block, rehearses backup and restore, and
   finally sets `DEPLOY_ENABLED` and the `SERVER_*` secrets on this repository.
4. **First deploy**: re-run the latest workflow on `main`, then promote the first admin after
   registering in the app:
   `sudo docker compose -f /etc/babylog/docker-compose.prod.yml exec backend php bin/console app:user:promote you@example.com`

## Importing a Baby+ export

`app:import:babyplus` reads breastfeedings and weights from a Baby+ JSON export into one of an
account's babies. The export is a family's data, so it never goes into this repository: copy it to
the server and pipe it in.

```bash
scp babyplus_data_export.json fruppel.de:~/
# Without --baby it lists the account's babies with their IDs, and "new" to create the export's baby.
sudo docker compose -f /etc/babylog/docker-compose.prod.yml exec -T backend \
  php bin/console app:import:babyplus - you@example.com --baby=new --dry-run < ~/babyplus_data_export.json
```

Drop `--dry-run` to write. Importing a later export again (with `--baby=<id>` this time) adds only
the entries that are new; entries deleted in Babylog stay deleted, and a feeding already logged in
Babylog at the same time is skipped. Delete the file from the server afterwards.
