# Babylog — CLAUDE.md

A baby tracker: babies with their caregivers, weighings, diaper changes and feedings (breastfeeding
with a per-side timer, bottles) and pumping. Symfony 8.1 API + React 19/Vite/TypeScript/Tailwind frontend + admin
frontend + MariaDB 11.4, fully Dockerized. PHP never runs on the host. Built after culivo (React,
two SPAs, bearer tokens, registration) with ferrum's port scheme and `/api/health`.

## Stack

| Layer          | Technology |
|----------------|------------|
| Backend        | Symfony 8.1, PHP 8.4, Doctrine ORM + Migrations |
| Frontend       | React 19, Vite 8, TypeScript, Tailwind v4 (`frontend/`) |
| Admin frontend | React 19, Vite 8, TypeScript, Tailwind v4 (`frontend-admin/`, own package.json) |
| Runtime        | FrankenPHP (Caddy + PHP in one container) |
| Database       | MariaDB 11.4 |

## Local dev

```bash
make up
make migrate && make migrate-test
make help                        # every target
```

**http://localhost:8096** (app) · **http://localhost:8096/admin/** (admin) · MariaDB on **3319** —
one above ai-roadmap's 8095 and 3318, continuing one port per app so every stack runs at once. One
port, split by path by the backend container's Caddy (`docker/Caddyfile`): `/api/*` → Symfony,
`/admin/*` → admin Vite, everything else → app Vite. Same-origin, so no CORS anywhere.

The first admin: register in the app, then `make console ARGS='app:user:promote you@example.com'`.
After that, admins can grant admin to others in the admin panel (never change their own).

## Domain

**Caregivers are equals.** A `Baby` has many `User`s (table `baby_caregiver`); whoever is one sees
and logs everything and can add another *existing* account by e-mail (nothing is mailed, so the
partner registers first). The last caregiver cannot leave — deleting the baby is the way, and that
deletes its entries for everyone (`ON DELETE CASCADE`). Someone else's baby or entry is a **404,
not a 403**; `ApiController::babyOf()` / `entryOf()` are the only lookups controllers use.

**Every entry is a row with a time and a creator**: `WeightEntry` (grams, int, 200–30 000),
`DiaperChange` (two flags `wet`/`dirty`: "Beides" is both, "Trocken" neither — so "wet today"
counts include both), `Feeding`. `createdBy` is `SET NULL` on account deletion.

**Baby settings beyond name and birth date are optional.** `birthWeight` (grams) is what the weight
page measures "% zur Geburt" against. `vitaminDFrom`: from that day on the home screen asks once a
day; a `VitaminDDose` per tick, at most one since the browser's local midnight (409 with the
existing one otherwise), undoable. Its time can be corrected afterwards, its day not: the browser
offers only the time, so no day gets two. The
card shows the seven days before today and opens the log of the last 90; days without a dose are
worked out in the browser, whose days they are. `pumpingSetsNextSide` (off by default): see
`nextSide` below.

**Feeding has a `type`: `breast`, `bottle` or `pumping`.** Beikost is a tab that says "Kommt bald".
It should become a further type of `Feeding`, listed and summed alongside, not a new table. Add the
type to `Feeding::TYPES` — and to `Feeding::MEALS`, as the baby eats — and give it its own
fields/factory.

**Pumping is not a meal**, though it is a `Feeding` row: `amountMl` (1–999) and `pumpedSides`
(`L`/`R`/`LR`, `sides` in the API), at one moment like a bottle. The baby ate nothing, so
`lastFeeding`, the meal counts and the admin's "Mahlzeiten" go by `Feeding::MEALS` and leave it out;
the summary has `pumpedMl` beside them.

**`nextSide` is the side not breastfed on last** (`FeedingRepository::nextSideOf()`, used by the
summary and `…/feedings/current`, so the home screen and the Stillen tab agree). Only with the baby's
`pumpingSetsNextSide` does pumping one side count like feeding on it; pumping both never changes the
suggestion, nor does a bottle.

**A bottle is a moment, not a duration**: `amountMl` (int, 1–500) and `milk` (`breast_milk` /
`formula`), `endedAt = startedAt`, never running — so it can be logged while the breastfeeding timer
runs. `startedAt` left out means now by the server's clock. The tab starts from the last bottle's
amount and milk. The Baby+ import checks
overlaps against breastfeedings only.

**The breastfeeding timer lives on the server**, so it survives reloads and both parents' phones
show the same one. A running feeding has `endedAt = null`; at most one side is active
(`activeSide` + `activeSince`), and `leftSeconds`/`rightSeconds` hold time *not* counting the
running stretch. Tap the other side → switch; tap the active side → pause; stop → `endedAt`;
"Zurücksetzen" deletes it. One running feeding per baby: starting another answers 409 *with the
running one*, which the frontend then shows. "Bearbeiten" on the start time of a running feeding
(`moveStart`) credits/debits the difference to the side running now (or last). Finished feedings
are corrected with `correct()`, which recomputes `endedAt = startedAt + left + right`. All of this
takes `$now` as an argument — `tests/Unit/Entity/FeedingTest.php` covers it without a clock.

**The browser counts on from the server's seconds**, not from `activeSince`: the API returns
seconds as of the server's now, and `useFeedingTimer` adds the time since the response arrived. A
phone with a wrong clock still shows the right duration. It polls every 15 s and on
`visibilitychange`, which is how the other parent's taps show up.

**Times are UTC everywhere on the server** (`Kernel::boot()` pins the zone; columns carry none). The
API writes ISO 8601 with `+00:00` and takes any offset; `Input::dateTime()` refuses the future
(1-minute grace). "Today" is the browser's: the home screen sends its local midnight as `since`.

**API conventions.** Bodies are read through `App\Api\Input` (German messages, 422 via
`InvalidInput`); responses are built in `App\Api\Payload` only. `JsonErrorSubscriber` turns every
HTTP exception under `/api/` into `{ "error": "…" }`. On PATCH, a missing field is kept and `null`
clears it. `GET …/feedings` lists the latest 200, or with `from`/`to` (at most 35 days) every
finished feeding overlapping that range — the week chart on the Stillen tab asks for its seven local
days that way.

## Auth

Bearer tokens, **one `ApiToken` row per signed-in device**, stored as SHA-256 only — signing in on
the admin or a second phone never signs the first one out, and logout ends only this device.
Login and register take `remember` ("Angemeldet bleiben"): with it the token slides to **a year**
from its last use and the browser keeps it in `localStorage`; without it, **12 hours** and
`sessionStorage`, gone with the tab. Sliding writes at most once a day (remembered) or once an hour
(session); expired rows of an account are deleted on its next sign-in. Addresses are stored and
matched lower-case. Public routes: `POST /api/auth/register`, `POST /api/auth/login`,
`GET /api/health`, `POST /api/button/diapers` (own token, below) — `RouteProtectionTest` holds the same list, asks the router for every `/api`
route and fails if anything else answers anonymously, or if an admin route answers a non-admin.
Admins see counts, never anyone's entries.

**A hardware button has its own token.** `ButtonToken` belongs to one baby and the caregiver who
created it, can only `POST /api/button/diapers` (header `Authorization: Button <token>`, checked in
`ButtonController`, not by the firewall), never expires, and stops working when its creator leaves
the baby. A change of the same kind within 60 s is answered with the existing one, so a repeated
press is not a second diaper. Issued and revoked from the console only (`app:button:create`,
`app:button:list`, `app:button:revoke`). The Shelly script that calls it is `shelly/diaper-button.js`;
setup in `docs/BUTTON.md`.

## Testing

```bash
make test          # PHPUnit, both suites (unit: no DB; functional: MariaDB `babylog_test`)
make migrate-test  # replay migrations into the test database
make test-e2e      # Playwright smoke test against the running stack
```

Same arrangement as culivo: `dbname_suffix` makes the test DB `babylog_test`; `docker/mariadb-init/`
creates it on first volume init (an older volume needs `docker compose down -v` once);
`phpunit.dist.xml` sets `APP_ENV` as both `<server>` and `<env>`. `ApiTestCase` empties every table
before each test and gets tokens through the real login endpoint.

## Frontend

German UI, mobile first (`max-w-lg`, bottom tab bar, bottom sheets), light mint page with emerald
for what can be tapped; rose only for reset/delete. A `Card`'s background is its `tone`, never a
`bg-` class passed in: two background classes are decided by stylesheet order, which is how the
home screen's running-feeding tile once rendered white on white. Cards and sheets are `bg-surface`,
never `bg-white`.

**Night theme** ("Darstellung" in Mehr: Automatisch / Hell / Dunkel, per device in localStorage):
`.dark` on `<html>` redefines the theme variables in `src/index.css` — slate turned around, the
light tints as dark ones — so components carry no `dark:` classes. Keep to the colours defined
there; one outside them (a new hue, a hex value in an SVG) will not follow. `index.html` sets the
class before the first paint, `src/lib/theme.ts` keeps it in step with the system. Two spaces, no semicolons (Vite template
style). Screens: Übersicht (summary), Mahlzeit (tabs; Stillen = timer + "Alle Einträge", Flasche and Abpumpen = amount + list, both `AmountTab` with an `AmountKind`), Windel,
Gewicht (chart + list), Mehr (babies, caregivers, account). Without a baby every route sends you to
"Mehr" to add one. The selected baby is remembered per device (`localStorage`).

## Production

Arranged like culivo/ferrum: one image `ghcr.io/fruppel/babylog` from
`docker/backend.prod.Dockerfile` (both SPAs built into `public/` and `public/admin/`,
`docker/Caddyfile.prod`), host Caddy → `127.0.0.1:8096`, own MariaDB container. The compose file
and deploy script live in fruppel-server (`apps/babylog/`, `deploy/deploy-app.sh`); CI only invokes
`sudo /usr/local/sbin/deploy-app.sh babylog main`. **The deploy job only runs once the repository
variable `DEPLOY_ENABLED` is `true`** — set it when the server side exists. See
`docs/DEPLOYMENT.md`.
