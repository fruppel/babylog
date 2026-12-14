# Deployment

Babylog deploys exactly like culivo and ferrum: one FrankenPHP image serving both SPAs and the API,
its own MariaDB container, the host's Caddy in front.

```
browser → Cloudflare → Caddy on fruppel.de (TLS) → 127.0.0.1:8094 → babylog container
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

1. **fruppel-server**: add `apps/babylog/` modelled on `apps/culivo/` — compose file with the
   `babylog` image (published on `127.0.0.1:8094:80`), a `babylog-database` MariaDB 11.4 on a
   `babylog-internal` network, and allow `babylog` in `deploy/deploy-app.sh`'s argument check.
2. **Server**: `/srv/www/babylog/` with `.env.local` from `.env.local.dist` (real `APP_SECRET`,
   database passwords), the root password in `/etc/babylog/db.env`.
3. **Host Caddy**: `babylog.fruppel.de { reverse_proxy 127.0.0.1:8094 }` with the Cloudflare
   origin certificate, plus the DNS record in Cloudflare.
4. **GitHub**: secrets `SERVER_HOST`, `SERVER_USER`, `SERVER_SSH_KEY` (optional `SERVER_PORT`);
   then the repository variable `DEPLOY_ENABLED=true`. Make the four CI jobs required checks on
   `main`.
5. First deploy, then promote the first admin:
   `docker compose -f /etc/babylog/docker-compose.prod.yml exec backend php bin/console app:user:promote you@example.com`
