# slimTDS

Slim-based Traffic Distribution System — a modern rewrite of
[zTDS v0.8.4](https://github.com/anonymous/ztds) on **PHP 8.5** +
**FrankenPHP** + **PostgreSQL 18** + **Bun/Tailwind 4/Alpine.js** + **Pest 5**.

**Documentation:** [slimtds.com/docs](https://slimtds.com/docs) — sources in
[slimtds-docs](https://github.com/izzipizzy/slimtds-docs). The landing page lives in
[slimtds-site](https://github.com/izzipizzy/slimtds-site). Both build and deploy on their
own; this repository holds only the application.

## Status

**M1** (scaffolding) — done.
**M2** (traffic engine) — done.
**M3** (admin polish + stats + Telegram + outgoing postbacks + backups + retention) — done (`v0.3.0-m3`).
**M4** (global offers + brand identity + dark mode + responsive shell) — **done** (`v0.4.0`).

### What changed in M4

- **Offers became global** — dropped `core.offers.campaign_id`. An offer is no longer "owned" by a campaign; relationship to campaigns is derived from `flows.target_offers` JSONB. One offer can be reused across many campaigns. New top-level CRUD at `/admin/offers/{new,/{id}/edit,/{id}/delete}`. Per-campaign `/admin/campaigns/{cid}/offers` is now a read-only "offers used by this campaign's flows" view.
- **Cross-domain pixel** — `/p/event` now ships permissive CORS (`Access-Control-Allow-Origin: *`) + OPTIONS preflight handler so any external lander can fire events into a campaign. See `docker-compose.pixel-test.yml`.
- **Brand identity** — `public/favicon.svg` (PCB / Circuit Chip mark in warm-stone palette), reusable PHP partials `_partials/chip-mark.php` + `_partials/wordmark.php` (light/dark variants).
- **Dark mode** — opt-in via `data-theme="dark"` on `<html>`, persists in `localStorage`, applied before paint to avoid flash. Toggle in admin sidebar bottom and login page footer.
- **Responsive shell** — fixed-position sidebar on desktop (≥901px), off-canvas drawer with backdrop on mobile, top-bar with menu button. Tables wrapped in `.tbl-scroll` with soft-fade scroll indicators.
- **CSS utility classes** — `.page-title`, `.section-title`, `.eyebrow`, `.label-uppercase`, `.meta-mono`, `.action-link`, `.danger-link`, `.breadcrumb`, `.input-underline`, `.btn-danger`, status-dot variants `{warn,error,info}`, `.form-row/.form-help/.form-error`. Sweeping inline `style=` out of view templates.
- **Browser test** — `tests/Browser/PixelCrossDomain.test.php` exercises real headless Chromium across 4 lander domains (3 pages each with internal nav → real `document.referrer`).

---

## What's in slimTDS

### Engine

- **Hot-path `/<slug>`** — handles organic traffic, resolves visitor, runs filter pipeline, picks offer, renders schema response
- **VisitorResolver** — cookie ID → server fingerprint (24h, IP+UA+lang hash) → FingerprintJS (30d) → new UUIDv7
- **GeoLookup** — MaxMind GeoLite2 City/Country/ASN (optional; silently skips if databases absent)
- **BotDetector** — bot IP list + ASN table + UA signatures; `bots:update` cron pulls from myip.ms
- **FilterCompiler** — JSONB filter → PHP closure; AND-groups within OR
- **OfferPicker** — weighted random selection with active-only guard
- **MacroExpander** — `{click_id}`, `{country}`, `{city}`, `{device_type}`, `{payout}`, `{rand:1-100}`, etc.
- **15 schema types** — HTTP 301–308, Meta refresh, Double Meta, iFrame, HTML page, Text, JSON, Curl forward, No Action, HTTP code, Formula
- **Async click logging** — UUIDv7, bot flag, all visitor metadata stored in `stats.clicks` (RANGE-partitioned, BRIN index)

### Pixel

- **`/p.js`** — FingerprintJS Community Edition with auto-fingerprint on load
- **`/p/event`** — server-side event ingestion, stored in `stats.pixel_events`
- **Per-campaign pixel page** — embed snippet + custom-event code sample at `/admin/campaigns/{id}/pixel`

### Session recording (rrweb)

- **Zero site-change** — rides on the existing `/p.js` pixel; rrweb is bundled inside and activates automatically when the script is loaded
- **`/p/rec`** — chunk-ingest endpoint; events land in `stats.rrweb_chunks` (daily-partitioned)
- **`rrweb:flush`** cron (every minute) assembles completed sessions and writes final records
- **`/admin/sessions`** — replay UI with campaign and activity filters. Records without mouse/touch movement, button presses or clicks are marked **possible bots**; this is a heuristic, not a confirmed bot verdict. The default view hides these records and includes all durations; unclassified records stay visible. Scrolling or typing alone does not satisfy this pointer-activity rule.
- **Historical activity** — after migrating, run `bin/console rrweb:classify --all` inside the app container to classify existing recordings in bounded batches. Missing or damaged chunks stay unclassified; replay events are preserved.
- **Settings** — `rrweb_sample_rate` (0–100 %) controls what fraction of visitors are recorded; `retention_rrweb_days` (default 7) controls partition retention

### Postback

- **Incoming `/postback`** — receives affiliate network callbacks; UPSERTs to `core.conversions` (idempotent on `subid+status`)
- **Unattributed events** — valid-token postbacks with missing, invalid or expired click IDs are retained as conversions with an attribution warning and acknowledged with HTTP 202. A separate configurable Telegram alert links to the raw request. Stable transaction IDs (or player IDs for registration/FTD) deduplicate retries; identity-free deliveries remain separate and are labelled as potentially repeated. Unknown tokens and token/click mismatches stay rejected.
- **Incoming delivery journal** — `/admin/conversions/postbacks` beside Conversions logs every new `/postback` request, including errors and retries, with request/response headers and bodies, sender/peer IPs, HTTP status and conversion links. Tokens/cookies are hidden on screen until explicitly revealed. No historical backfill. Daily retention removes logs after 30 days; request/response bodies retain at most 1 MiB/64 KiB, with full request size and SHA-256. Binary bodies are shown as Base64.
- **Outgoing S2S** — `core.postback_deliveries` outbox; worker with exponential-backoff retry (`postback:deliver` cron)
- **Per-offer postback URLs** with `{click_id}`, `{payout}`, `{status}` macro substitution

### MCP server

- **`POST /mcp`** — [Model Context Protocol](https://modelcontextprotocol.io) server so an AI client (Claude Code, Codex, Cursor, ...) can query an instance's traffic reports: campaigns, offers, clicks, conversions, pixel events. Ten fixed read tools, no raw SQL; every read runs in a read-only, 15s-capped transaction. Separate write keys, each with an explicit tool allowlist, add `create_campaign`, `create_offer`, `update_offer` and `update_flow_offers`, with every change logged. See `docs/MCP.md`.
- One API key per instance, generated from **Settings → MCP**; IPs are masked to `/24`/`/48` by default before they reach an LLM provider.
- Connect with `claude mcp add --transport http slimtds https://tds.example.com/mcp --header "Authorization: Bearer stds_YOUR_KEY"`. Full setup for every client, the tool reference and the security model: [docs/MCP.md](docs/MCP.md).

### Admin

- **Campaigns** — Base58 slug, soft-delete (trash mode), pagination + search
- **Offers** — global, top-level CRUD at `/admin/offers`. An offer is reusable across multiple campaigns through their flows. Postback token with rotation, macro URL builder, outgoing S2S postback URL templates per offer
- **Flows** — Alpine.js AND-in-OR filter builder with country/device/OS/browser/lang datalists, 15 schema types, weighted offer targets (offer selector lists ALL global offers)
- **Campaign workspace** — one-page hub: live slug URL, pixel snippet, derived offers list (used by campaign flows), postback patterns per offer, danger zone
- **`/admin/clicks`** — click log viewer with filters (campaign, country, device, date range), 7-day window
- **`/admin/conversions`** — conversion log with status breakdown
- **`/admin/statistics`** — ECharts time-series (clicks/conversions/revenue) + KPI cards + country/device breakdown
- **Per-campaign stats** — individual campaign dashboard at `/admin/campaigns/{id}/stats`
- **`/admin/settings`** — partition retention policy (clicks / pixel events / visitors)
- **Login + auth** — session-based, rate-limited (IP + login + cookie), must-change-password enforcement, audit log
- **i18n** — RU/EN via symfony/translation with proper Russian plurals; switchable from UI (incl. login page)
- **Brand + theme** — chip-mark logo, dark/light mode toggle (persisted, no flash on reload)

### Ops / Cron

| Command | Schedule | Purpose |
|---|---|---|
| `partitions:rotate` | daily | Create future month partitions; drop old partitions past retention |
| `bots:update` | weekly | Pull fresh bot-IP/ASN list from myip.ms |
| `geoip:check` | monthly | Warn if GeoLite2 databases are stale |
| `db:vacuum` | weekly | VACUUM ANALYZE on high-write tables |
| `telegram:digest` | daily | Send click/conversion/revenue summary to Telegram |
| `telegram:alerts` | hourly | Alert on anomalies (high bot rate, DB lag, etc.) |
| `db:backup` | daily | `pg_dump` to `/var/backups/`, keep last N dumps |
| `postback:deliver` | every 2 min | Flush outgoing postback outbox with exponential retry |
| `stats:refresh` | every 5 min | Refresh `clicks_hourly` materialized view |
| `rrweb:flush` | every minute | Assemble completed rrweb chunk sequences into session records |

### CI/CD

**GitHub Actions** — lint + PHPStan + the unit, integration and arch suites on every push
(`.github/workflows/ci.yml`); on a `v*` tag, a runtime image is built and pushed to GHCR
(`.github/workflows/release.yml`).

### Tests

- **~227 tests** — unit (38) + integration (182) + arch (7) — all green on every push, run against isolated `slimtds_test` DB
- **Browser tests** (opt-in) — Pest 5 browser suite in `tests/Browser/`, skip-guarded with `BROWSER_TESTS=1`. Includes `PixelCrossDomain.test.php` that drives Chromium through 4 lander domains × 3 pages each, validating CORS + referrer attribution + FingerprintJS visitor stability across origins.

---

## Quick start (dev)

> Installing on a fresh server instead? Hand [`docs/AI-INSTALL-PROMPT.md`](docs/AI-INSTALL-PROMPT.md)
> to a coding agent — it follows [`docs/AI-INSTALL.md`](docs/AI-INSTALL.md) from bare OS to a
> smoke-tested install.

Requirements: **Docker Desktop** or **OrbStack** (recommended — provides auto-HTTPS `.local` domains via container labels).

```bash
git clone https://github.com/izzipizzy/slimtds.git
cd slimtds

# Copy env template and fill local secrets (generates APP_SECRET + ADMIN_PASSWORD)
make env

# Bring up db + app + cron
make up

# Run migrations
make migrate

# Seed dev data (1 admin + 3 campaigns + 5 offers + 10 flows)
make seed

# Open in browser
# https://slimtds.local/admin/login  — login "admin", password shown in make env output
```

---

## Project layout

```
slimTDS/
├── bin/console                    # Symfony Console CLI entry
├── config/
│   ├── app.php                    # Slim app factory
│   ├── di.php                     # PHP-DI container
│   ├── routes.php                 # All HTTP routes
│   └── frankenphp/                # Caddyfile.{dev,cf,direct}
├── docker/
│   ├── Dockerfile                 # multi-stage: assets-builder (Bun) + vendor (Composer) + runtime (FrankenPHP)
│   ├── entrypoint.sh              # picks Caddyfile by DEPLOY_MODE
│   └── supercronic/crontab
├── docker-compose.yml             # base
├── docker-compose.override.yml    # dev (auto-merged by Docker Compose)
├── docker-compose.prod.cf.yml     # prod behind Cloudflare
├── docker-compose.prod.direct.yml # prod with Let's Encrypt (Caddy)
├── migrations/                    # Phinx migrations
├── public/
│   ├── index.php                  # Slim entry point
│   ├── assets/                    # built CSS/JS with content-hash names (gitignored)
│   └── p.js                       # pixel tracker (built by Bun, gitignored)
├── resources/
│   ├── css/app.css                # Tailwind 4 + custom @layer
│   ├── js/
│   │   ├── app.js                 # Alpine + flowBuilder component
│   │   └── pixel.js               # FingerprintJS CE pixel tracker
│   ├── translations/              # messages.{ru,en}.yaml
│   └── views/
│       ├── layouts/{admin,public}.php
│       └── admin/{login,password,dashboard,campaigns,offers,flows,
│                  clicks,conversions,statistics,settings}/
├── src/
│   ├── Admin/                     # Controller/Form/Middleware/Repository/Command
│   ├── Engine/                    # ClickHandler, VisitorResolver, GeoLookup, BotDetector,
│   │                              #   FilterCompiler, FlowMatcher, OfferPicker, MacroExpander,
│   │                              #   Schema/* (15 types), SchemaRegistry
│   ├── Pixel/                     # ScriptController, EventController
│   ├── Postback/                  # PostbackController, OutgoingDeliveryWorker
│   ├── Stats/                     # StatsRepository, ClickAggregator
│   ├── Cron/Command/              # All console commands
│   └── Shared/                    # Auth/Asset/Db/I18n/RateLimit/Session/View/Telegram
├── geoip-data/                    # MaxMind .mmdb files (gitignored, populated by geoipupdate)
├── scripts/build.ts               # Bun build script
├── tests/
│   ├── Unit/                      # Pure function tests
│   ├── Integration/               # DB-backed tests
│   ├── Arch/                      # pest-plugin-arch invariants
│   └── Browser/                   # Pest 5 browser tests (opt-in)
├── composer.json
├── package.json
├── pest.xml
└── README.md
```

---

## Three deployment modes

| Mode | Compose command | TLS | Real-IP source |
|---|---|---|---|
| **dev** | `docker compose up` | OrbStack auto-HTTPS via `dev.orbstack.domains=slimtds.local` label | local |
| **prod-cf** | `docker compose -f docker-compose.yml -f docker-compose.prod.cf.yml up -d` | Cloudflare terminates TLS; the origin is HTTP on `:80` | `CF-Connecting-IP` header |
| **prod-direct** | `docker compose -f docker-compose.yml -f docker-compose.prod.direct.yml up -d` | Caddy auto-TLS via Let's Encrypt | trusted proxies only |

CF mode: `DEPLOY_MODE=cf_flex` (HTTP :80 origin, Cloudflare terminates TLS). `cf_full` is
not implemented — it never wired up an Origin Certificate and the container refuses to
start in it; see [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md).
Direct mode: set `DEPLOY_MODE=direct` and `DOMAIN=tds.example.com` in `.env`.

See [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) for full production setup instructions.

---

## Updating an existing install

Production runs from a **git checkout and builds its own image** — `docker-compose.yml`
carries `build:` and is the base layer for both prod overlays. So an update is: pull, rebuild,
migrate. There is no `docker pull` step.

### For a human

```bash
cd /path/to/slimTDS

# 1. Back up first. Restoring is only possible if you did this.
docker compose -f docker-compose.yml -f docker-compose.prod.cf.yml \
  exec app php bin/console db:backup

# 2. Get the new code
git fetch origin
git log --oneline HEAD..origin/main     # read what you are about to deploy
git pull --ff-only origin main

# 3. Rebuild and restart. --build is required: plain `up -d` reuses the old image.
#    Export the build identity first. These reach the image as build args, and
#    the Makefile is what normally exports them — but `make` must not be used
#    here (it applies the dev overlay), so an un-exported variable bakes an
#    empty version and the footer reports `unknown`.
export APP_VERSION=$(git describe --tags --always --dirty --match 'v*')
export APP_COMMIT=$(git rev-parse --short HEAD)
export APP_BUILD_DATE=$(date -u +%Y-%m-%dT%H:%M:%SZ)
export APP_BUILD_KIND=source
docker compose -f docker-compose.yml -f docker-compose.prod.cf.yml up -d --build

# 4. Migrate
docker compose -f docker-compose.yml -f docker-compose.prod.cf.yml \
  exec app php bin/console db:migrate

# 5. Verify
docker compose -f docker-compose.yml -f docker-compose.prod.cf.yml ps
curl -sS -o /dev/null -w '%{http_code}\n' https://your.domain/admin/login   # expect 200
```

Swap `docker-compose.prod.cf.yml` for `docker-compose.prod.direct.yml` in direct mode.

**Do not use `make migrate` on a production server.** It runs bare `docker compose`, which
auto-merges `docker-compose.override.yml` — the dev overlay, present in every checkout. That
bind-mounts the host source over `/app` and forces `DEPLOY_MODE=dev`. Always pass the `-f`
pair explicitly, which suppresses the override.

Assets need no separate step: `public/assets/` and `p.js` are produced by the
`assets-builder` stage inside the image, so `--build` refreshes them.

If step 3 or 4 fails, the previous image is still on the host. Roll back with
`git reset --hard <previous-sha> && docker compose -f … up -d --build`, and restore the
step-1 dump only if a migration already changed the schema — see
[docs/DEPLOYMENT.md](docs/DEPLOYMENT.md#backup-and-restore).

### For an AI agent

Same rules as [`docs/AI-INSTALL.md`](docs/AI-INSTALL.md) §0 apply: non-destructive, never
print secrets, never edit application source, report honestly. Additionally:

1. **Back up before anything else.** Run step 1 above and confirm a new `.dump` appears in
   `var/backups/`. No backup, no update — full stop.
2. **Read the incoming diff before applying it.** Run `git log --oneline HEAD..origin/main`
   and `git diff --stat HEAD..origin/main`. If it touches `migrations/`, say so in your
   report before proceeding.
3. **Never `git pull` without `--ff-only`.** A merge commit created by an agent on a
   production checkout is how the histories in this project diverged in the first place.
4. **Never `git pull --ff-only origin main` from anywhere but this server's own remote.** Pull
   what the checkout was installed from; nothing else shares its history.
5. **Always pass both `-f` files.** Every command in this section is written that way for a
   reason; a bare `docker compose` silently applies the dev overlay.
6. **Verify before reporting success.** All containers `running`, `/admin/login` returns 200,
   and `docker compose … exec app php bin/console db:migrate` reports no pending migrations
   on a second run. If any check fails, roll back and report the failure — a half-applied
   update described as done is worse than a failed one.
7. **Stop conditions.** Working tree not clean → stop, do not stash. `git pull --ff-only`
   rejected → stop, the checkout has diverged. Migration exits non-zero → stop, roll back,
   report.

---

## Architecture decisions

The design rests on 23 numbered decisions (D1–D23). The ones worth knowing before reading the code:
- **D2** FrankenPHP worker mode everywhere (admin + engine). Classic mode is a fallback (`FRANKENPHP_WORKER_MODE=0`).
- **D3** RANGE-partitioned `stats.clicks`, `stats.pixel_events`, `stats.visitors_fingerprints` with BRIN on `created_at`.
- **D5** Flow filters = AND-groups within OR, stored as JSONB.
- **D7** Visitor ID: cookie → server-FP (24h, hash(ip+ua+accept-lang+salt)) → FingerprintJS CE (30d) → new UUIDv7.
- **D13** Campaign slug: Base58 (Bitcoin-style, excludes `0/O/I/l`), 6 chars, or custom alias `^[a-zA-Z0-9]{3,16}$`.
- **D19** 15 Keitaro-like schema types per flow (HTTP 301–308, Meta/Double Meta, iFrame, HTML, Text, JSON, Curl, No Action, HTTP Code, Formula).

---

## Testing the pixel from multiple domains

A standalone compose runs 4 mini-sites on distinct OrbStack `.local` domains, each a 3-page lander (`/`, `/about`, `/pricing`) with the same campaign pixel installed. Internal navigation between pages produces real `document.referrer`, so this also exercises the referrer chain.

```bash
make pixel-test-up    # docker compose -f docker-compose.pixel-test.yml up -d
```

Then open in a browser:

- `https://lander-a.local/` (+ `/about`, `/pricing`)
- `https://lander-b.local/`
- `https://lander-c.local/`
- `https://lander-d.local/`

Each loads the pixel via `<script async src="https://slimtds.local/p.js?c=demo01">`. Page-load auto-fires `pageview`, the index page has a buttoned custom event (`purchase`/`signup`/`add_to_cart`/`engagement`). Internal nav fires `view_about` / `view_pricing` events.

Watch the stream in `/admin/pixel` — Referrer column shows the source page (`https://lander-a.local/about` etc.).

```bash
make pixel-test-down
```

Headless verification via Playwright (Node, runs from host):

```bash
node /tmp/pixel-test.mjs   # walks all 4 sites + 3 pages each, verifies events + statuses
```

---

## Make targets

| Target | Description |
|---|---|
| `make env` | Copy `.env.example` → `.env` and generate `APP_SECRET` + `ADMIN_PASSWORD` |
| `make up` | Start dev stack |
| `make down` | Stop stack |
| `make restart` | Recreate app container (pick up code changes) |
| `make logs` | Tail app logs |
| `make shell` | Shell into app container |
| `make psql` | Open psql shell against dev DB |
| `make migrate` | Run Phinx migrations |
| `make seed` | Populate dev data (idempotent) |
| `make seed-fresh` | Wipe + re-seed dev data |
| `make test` | Run all suites: unit + integration + arch |
| `make test-unit` | Unit tests only |
| `make test-integration` | Integration tests only |
| `make test-arch` | Architecture tests only |
| `make test-browser` | Browser tests (requires Playwright + running stack) |
| `make stan` | PHPStan level 6 |
| `make build` | Rebuild Docker image |
| `make build-assets` | Rebuild Bun/Tailwind assets only |
| `make pixel-test-up` | Start 4-domain pixel test stand (`docker-compose.pixel-test.yml`) |
| `make pixel-test-down` | Stop pixel test stand |
| `make prod-up-cf` | Start prod stack behind Cloudflare (`docker-compose.prod.cf.yml`) |
| `make prod-up-direct` | Start prod stack with Caddy auto-TLS (`docker-compose.prod.direct.yml`) |
| `make prod-down` | Stop the active prod stack (CF or direct) |
| `make deploy` | Show deployment guide (see `docs/DEPLOYMENT.md`) |
| `make clean` | Remove `.env`, `vendor/`, `node_modules/`, `public/assets/` |

---

## Key URLs (dev stack)

- `https://slimtds.local/` — redirects to `/admin`
- `https://slimtds.local/__health` — JSON health check
- `https://slimtds.local/admin/login` — admin login
- `https://slimtds.local/admin/campaigns` — campaigns CRUD
- `https://slimtds.local/admin/offers` — global offers CRUD (M4)
- `https://slimtds.local/admin/flows` — cross-campaign flows list
- `https://slimtds.local/admin/clicks` — click log viewer
- `https://slimtds.local/admin/conversions` — conversion log
- `https://slimtds.local/admin/pixel` — cross-campaign pixel events feed (with Referrer column)
- `https://slimtds.local/admin/statistics` — statistics dashboard
- `https://slimtds.local/admin/settings` — retention settings
- `https://slimtds.local/demo01` — engine redirect (seeded campaign)
- `https://slimtds.local/p.js` — FingerprintJS pixel tracker
- `https://slimtds.local/postback` — incoming postback endpoint

---

## Docs

- [docs/TESTING.md](docs/TESTING.md) — test isolation, suites, browser tests
- [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) — production deployment (all three modes)
- [docs/MCP.md](docs/MCP.md) — MCP server: client setup, tool reference, security notes

---

## License

Licensed under the **GNU Affero General Public License v3.0 or later** (AGPL-3.0-or-later) — see [LICENSE](LICENSE).

You can self-host and modify slimTDS freely. If you run a modified version as a network service for others, the AGPL requires you to make your modified source available to those users.

## Popups and Offer Studio

The conversion plugin shows a popup on sites that already carry the pixel. It is
off by default and needs two switches: **Settings → Plugins** (global, with a
1–300 second delay, default 8) and the popup checkbox on each campaign. Sites
declare their campaign through the pixel URL (`/p.js?c=<slug>`); a page that
declares conflicting campaigns shows no popup.

Buttons use an element marked `data-site-cta`, `data-offer-link` or
`data-slim-destination` when the page has one, including its handlers and
target. Otherwise they open the campaign declared by the pixel, keeping the
page's GET parameters.

Three built-in designs are used until **Offer Studio** (`/admin/offer-studio`)
saves and enables its own selection of layouts, offer texts and images. The
bundled texts and amounts are samples: replace them with offers you are entitled
to show before using them on live traffic.

“Wait for visitor activity” is on by default: besides the delay, showing a popup
takes two different trusted interactions at least 500 ms apart. Known bots and
webdriver are always excluded. Content is prepared invisibly, and a failed
preparation is discarded within 8 seconds without blocking the site. The
renderer covers 77 languages and variants, RTL included, and picks the currency
by GeoIP with USD as the fallback. Amounts are never converted by exchange rate.

Sites with the pixel need no HTML changes. Without it:

```html
<script defer src="https://YOUR-TDS-DOMAIN/plugins.js" data-slim-plugins data-slim-campaign="SLUG"></script>
```

With `data-slim-campaign` the page must mark its own CTA as described above.
CSP must allow the TDS origin in `script-src`, `frame-src` and `connect-src`,
plus inline styles. Local previews: `npm run preview:offers` and
`npm run preview:plugins`.
