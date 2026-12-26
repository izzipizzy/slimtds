# Changelog

Русская версия — [CHANGELOG.ru.md](CHANGELOG.ru.md).

This file is the machine-readable source for `scripts/publish.sh`: the target
version's section becomes the GitHub release body, and the release section
immediately below it names the published predecessor whose tag supplies the
public parent. A prepared target may carry a `## [x.y.z]` heading when explicitly
marked as unpublished; all predecessor headings must name published releases.
Versions before the public repository remain under the plain heading at the bottom.

## [0.10.2] — 2026-12-27

### Security

- Updated Slim to 4.16.3 to fix two denial-of-service vulnerabilities in XML request parsing.
- Updated Slim PSR-7 to 1.9.0 to fix header normalization behind reverse proxies, unintended header changes in `withAddedHeader()`, and cookie attribute injection.

### Dependencies

- Updated rrweb to 2.4.2, Playwright to 1.66.1, and compatible PHP and JavaScript dependencies.

## [0.10.1] — 2026-12-17

### Security

- Login and MCP rate limits now count the real client IP behind Cloudflare.
  Before, they counted the Cloudflare edge, so one attacker spread over many
  edges barely hit the per-IP limit, and the login audit log showed edge
  addresses. Caddy passes its `{client_ip}` (which honours `trusted_proxies`)
  to PHP as `SLIMTDS_CLIENT_IP`; a client cannot set it with a header.
  Cloudflare's IPv6 ranges are now trusted too.
- Whitespace around the login no longer buys a fresh set of attempts: ` admin`
  and `admin` share one limit, as they already shared one account.
- The pixel drops events whose name is not a name: it must start with a letter
  and contain only letters, digits and `_ . : -`, up to 64 characters. Scanner
  probes such as `sleep(15)` no longer land in "Top events". Nothing was ever
  executed: storage is parameterised and output escaped.

### Runtime

- FrankenPHP 1.14.1 (three security fixes), Symfony 8.2.2 and other patch
  updates.

### Upgrading

Rebuild the images; no migrations. If you run your own Caddyfile, add
`env SLIMTDS_CLIENT_IP {client_ip}` inside every `php_server` block — without
it the limits fall back to the connecting address.

## [0.10.0] — 2026-12-11

### MCP write keys

- The MCP server can now change data through separate `stdw_` write keys.
  Each key calls only the tools ticked for it; the existing `stds_` key stays
  read-only and cannot see or call a write tool.
- New write tools: `create_campaign`, `create_offer`, `update_offer` and
  `update_flow_offers`. They validate with the same forms as the admin UI,
  take only `http(s)` URLs, and cannot select the curl proxy schema or change
  the URL of an offer a curl-proxy flow rotates.
- Every write is logged in `core.mcp_write_log` in the same transaction as the
  change. Keys are created, scoped and revoked under **Settings → MCP**, with
  the latest changes listed below them.
- New read tool `list_offers`; `get_campaign` now returns flow, schema and
  offer ids. See `docs/MCP.md`.

### Other

- The campaign form states the custom slug rule (3–16 letters and digits, no hyphens).

### Runtime

- Patch and minor dependency updates: Slim 4.16.1, slim/psr7 1.8.2,
  Symfony 8.2.1, Pest 5.4.0, PHPStan 2.4.0, rrweb 2.4.0, Alpine.js 3.17.6.

### Upgrading

Back up the database, rebuild the images and run migrations (one new one).

## [0.9.0] — 2026-12-01

### Popups and Offer Studio

- A conversion plugin shows popups on sites that carry the pixel. Off by default
  globally and per campaign. Three built-in designs, a 1–300 second delay, an
  activity check, bot exclusion, 77 languages and variants, currency by GeoIP.
- Offer Studio (`/admin/offer-studio`) picks the designs, offer texts and images,
  with a live preview. Bundled texts and amounts are samples:
  replace them before showing popups to live traffic.

### Offers and postbacks

- Link and postback templates for Affiliate Control, Keitaro, Affilka/SOFTSWISS
  and other networks; separate registration, first deposit, deposit, CPA,
  revshare and chargeback events with duplicate protection.
- Incoming postback journal at `/admin/conversions/postbacks`, kept 30 days.
  **It records every request after the update, including tokens in headers and
  query strings.** They are hidden on screen until revealed.
- Postbacks with a valid token but no usable click ID are kept and answered
  with HTTP 202, with an optional Telegram alert.

### Fixed

- An explicit Russian language choice is respected; page scrolling is locked
  while a popup is open.

### Runtime

- PHP 8.5.13, FrankenPHP 1.14.0, PostgreSQL 18.7, Bun 1.4.5, Slim 4.16.0,
  Symfony 8.2, rrweb 2.2.2.

### Upgrading

Back up the database, rebuild the images and run migrations (five new ones).
If you maintain your own Caddy configuration, route `/p.js` through PHP and serve
`/plugins.js` as in the bundled files. Sites with a CSP must allow the TDS origin
in `script-src`, `frame-src` and `connect-src`, plus inline styles.

## [0.8.1] — 2026-10-23

- Update the runtime to PHP 8.5.12 (security release) and FrankenPHP 1.13.2.
- Update Bun to 1.4.3 and Alpine.js to 3.17.5.
- Refresh Composer dependencies, including Symfony 8.1.9, Pest 5.3.3 and PHPStan 2.2.17, with the required PHPUnit and ParaTest updates.
- Pin the browser-test PHP image to 8.5.12.

## [0.8.0] — 2026-10-06

Net application changes since public 0.7.3.
The documentation/landing site is a separate repository and is not shipped here.

### Traffic analysis and administration

- A bearer-authenticated MCP endpoint exposes nine read-only tools:
  `list_campaigns`, `get_campaign`, `traffic_summary`, `traffic_timeline`,
  `traffic_breakdown`, `list_clicks`, `visitor_journey`, `conversions_summary`
  and `pixel_summary`. Report calls use database-enforced read-only transactions
  and a 15-second statement timeout. Settings → MCP provides key generation,
  regeneration/revocation and client setup snippets; keys are shown once and
  stored as hashes. IPs are masked to IPv4 `/24` and IPv6 `/48` by default.
  The bundled traffic-analysis skill is available at `/mcp/skill`.
- Date-range filters on clicks, pixel events, sessions and conversions, rolling
  period presets, a country filter on pixel events, and click KPI cards/top
  lists. Pixel charts now use the same filters as their lists. Filter URLs no
  longer carry CSRF tokens, and nested filter/action forms are fixed.
- Signed campaign and flow test links use `_t`; `_geo` overrides the test
  country and `_dbg=1` returns a routing trace. Campaign tests follow normal
  routing; flow tests pin the selected flow. Pixel lander buttons retain the
  test key. Reserved route names cannot be campaign aliases.

### Sessions and removal of Clickunder

Session lists and replay pages now share the admin design and light/dark theme.
Replay uses a scaled viewport without enlarging mobile recordings, localized
controls and guarded load/player errors. Browser regression tests exercise real
rrweb recording, persisted events and replay controls; a dedicated Docker
browser-test runner supplies Chromium and its supported dependencies.

Sessions now display an interaction badge and filter. Recordings without mouse
movement, button presses, clicks or touch are marked **possible bots**; this is
a heuristic, not a confirmed bot verdict. Scrolling or typing alone do not qualify. The default hides these recordings
and includes all durations. Unclassified recordings remain visible. Historical
recordings can be processed in bounded batches with `bin/console rrweb:classify
--all`; missing or damaged chunks stay unclassified and replay data is preserved.

Clickunder is fully removed from the UI, routes (including `/p/play`), pixel,
active application code and campaign/flow schema. Overlay/redirect/random modes
and `_eng` support are gone; ordinary signed test links remain. Historical
migration files are retained for forward upgrades.

### Runtime and reproducible builds

PHP **8.5 is now the minimum**. The pinned runtime uses PHP 8.5.11,
FrankenPHP 1.12.7, Slim 4.15.3 and PostgreSQL 18.6. Dependencies move to Symfony
8.1, Pest 5, PHPUnit 13 and PHPStan 2, with compatibility updates for those APIs.
Root Bun dependencies and locks are refreshed (including rrweb 2.1.7, ECharts
6.1.0, FingerprintJS 5.2.0, Alpine 3.17.4 and Tailwind 4.3.3). Docker images
and CI actions are pinned by SHA; builds consume frozen locks.

This is not a claim that every advisory is fixed: the recorded root Bun audit
still reports a high-severity `braces` advisory in the build/watch dependency
chain. Hosted CI execution and runner support for the updated action runtimes
remain unverified locally.

### Saved engine benchmark

Median throughput from the saved 2026-10-04 comparison:

| Response | Connections | Before req/s | After req/s | Change |
|---|---:|---:|---:|---:|
| Redirect 302 | 16 | 1581.9 | 1698.6 | +7.4% |
| Redirect 302 | 50 | 1574.4 | 1685.9 | +7.1% |
| No matching flow 403 | 16 | 1589.0 | 1774.4 | +11.7% |
| No matching flow 403 | 50 | 1679.8 | 1776.8 | +5.8% |

Before is archived source `a367ffc` on PHP 8.4.24 / FrankenPHP 1.12.6;
after is the updated application/runtime stack. **This is not a direct 0.7.3
comparison. Both databases use PostgreSQL 18.6.** There were 24 trials,
400100 expected responses and zero unexpected responses/transport errors.
Each cell uses three 10-second trials on a shared host. Several ranges overlap;
these synthetic engine results do not guarantee a production or universal
speedup and do not isolate the effect of any single dependency.

[Methodology and limitations](https://github.com/izzipizzy/slimtds/blob/v0.8.0/docs/BENCHMARK-2026-10-04.md)
and [per-trial CSV](https://github.com/izzipizzy/slimtds/blob/v0.8.0/docs/benchmarks/2026-10-04/results.csv)
are pinned to the release tag. Full raw
artifacts are retained outside the public repository.

### Upgrade and recorded validation

Take a **full backup** before upgrading, including the database and deployment
configuration. Follow the [update procedure](https://github.com/izzipizzy/slimtds/blob/v0.8.0/README.md#updating-an-existing-install)
and run all pending migrations before serving the new application. From 0.7.3,
these include `20260919000001_engagement_mode` (historical addition),
`20260921000001_auth_events_mcp_key` (MCP key audit events), and
`20261004000001_remove_engagement_mode` (drops campaign/flow engagement columns), and
`20261004000002_rrweb_session_interaction` (nullable activity flag and indexes), and
`20261005000001_rrweb_pointer_activity` (invalidates earlier, broader activity labels).
After upgrading, run `bin/console rrweb:classify --all` to rebuild labels from preserved recordings.
Do not skip the historical addition. Rolling back the removal recreates disabled
defaults; it **cannot recover removed settings**. Older code needs those columns
restored before it can serve traffic; recovering their values requires the backup.

Prior application validation, recorded before this release preparation: 646
Unit/Integration/Arch tests, 12 Chromium browser tests, and PHPStan level 6 clean.
The removal and session-interaction migrations were applied, rolled back and reapplied on an isolated
restored database copy. These are recorded results, not application tests rerun
for this documentation-only preparation.

## [0.7.3] — 2026-08-28

A one-file release: 0.7.2 could not be built from this repository.

### The pixel would not bundle

`resources/js/pixel.js` carried the entry-referer block twice — the same
capture written once with `let`/`const` and once with `var`, both kept by the
merge that reconciled the two lines of development. Bun refuses that outright
with `entryRef has already been declared`, so `make build-assets` failed, and
with it every fresh install: the admin UI resolves its asset URLs through
`manifest.json`, which never got written.

This release is 0.7.2's tree with the duplicate `var` block removed. The
`let`/`const` version is kept — that is the one the bundle was always meant to
carry. Nothing else changed.

The fix was made seventeen minutes after 0.7.2 was tagged and so missed it; the
0.7.2 tag still carries the broken file. `make test` could not have caught it
either — the suite does not build assets. The failure surfaced where it should
have, in the image build, which is why no running deployment was affected.

## [0.7.2] — 2026-08-26

Two lines of development that had drifted apart are one line again.

The public releases were cut from a branch that development had since moved
away from, so this repository was missing work that had been shipping here for
weeks, and carrying work that had never shipped. Reconciling them is most of
this release. Version 0.7.1 existed only internally and was never published;
its changes are included below.

### Translations

The Russian and English catalogues are whole again — the pass that translated
the admin chrome, the filters, the empty states and the campaign workspace had
never reached the development line. Around three hundred lines per language.

### It no longer reports your visitors to someone else

`resources/views/layouts/public.php` carried a hard-coded beacon pointing at
one specific installation. That layout renders the login page, so any
deployment built from this source — including one you built yourself — sent
its visitors there. The tag is now driven by `PUBLIC_PIXEL_SRC` and emits
nothing when unset.

### Images stop carrying secrets

`.dockerignore` now keeps `.env` and a host `vendor/` out of the build context.
Baking the former put `APP_SECRET`, the database password and the MaxMind and
Telegram tokens into image layers, readable by anyone who could pull the image;
the latter shipped pest, phpstan and faker into production.

### Publishing

`scripts/publish.sh <x.y.z>` replaces the manual release ritual. It projects
the tree of the published commit minus `.publicignore`, commits it as a child
of the public tip, pushes branch and tag atomically, and cuts the release from
this file. `make release-publish VERSION=x.y.z [DRY=1]` is the wrapper;
`make test-publish` runs the pipeline's own suite.

That ritual is also why an internal design document shipped with 0.7.0. It is
excluded now and this release removes it; the 0.7.0 tag still carries it.

### Build identity

The four `APP_BUILD_*` values reach the image as build args, and the Makefile
is what exports them — but a production update runs `docker compose` directly,
on purpose, so nothing exported them there and the image baked empty strings.
The documented procedure now does, and `git describe` is restricted to release
tags: a `rollback/...` tag on a checkout was otherwise free to become the
reported version.

### Licensing

`LICENSE` and the licence declarations now say AGPL-3.0-or-later in the
development line too, matching what this repository has carried since its first
release.

### Also

A demo deploy mode with its own Caddyfile and a four-hourly reset, `db:seed-stats`,
and `cf_full` refusing to start rather than serving a plaintext origin while
claiming an encrypted one.

## [0.7.0] — 2026-08-24

The admin footer used to print `getenv('APP_VERSION') ?: 'v0.5.5'`. `APP_VERSION` was set nowhere in the repository, so the fallback always won and every deployment claimed a version that existed only in a template. This release makes the footer tell the truth.

### Build identity

Baked at image build time, in two distinct kinds:

- **release** — stamped by CI from the tag it built. The release workflow now fails the build if the tag or revision cannot be resolved.
- **source** — from `git describe` in a local build, shown as a source build with an `src` marker.

They are never mixed behind one variable. The nearest *reachable* tag is not the newest tag in a repository, so a source checkout comparing itself to upstream can confidently report "behind" for a build that has actually diverged. A source build therefore never claims to be current or behind.

### Update check

`version:check` runs twice daily and reads GitHub's `releases/latest` into a typed single-row `core.update_status`.

- Redirects disabled — PHP streams follow them by default and would forward the `Authorization` header to the target host.
- Every response field validated; `tag_name` must parse as semver; `html_url` is ignored. All URLs are built locally from a validated `owner/repo` slug against constant hosts, so the operator picks the repository but never the host that receives the token.
- `last_attempt_at` and `last_success_at` are separate, because one timestamp cannot mean both "when did we last try" and "how old is this answer".
- A failed attempt keeps the last good answer but exits non-zero, so `core.cron_runs` records it. Freshness ages out into a `stale` state rather than letting an old verdict stand forever.

### Footer

Five states with a strict precedence order. Only `behind` carries links — to the release page, plus a "how to update" link pinned to that release so the instructions match the version being offered. Status resolution never throws: the footer is decorative and must not be able to 500 an admin page.

### Upgrading

See [Updating an existing install](https://github.com/izzipizzy/slimtds/blob/v0.7.0/README.md#updating-an-existing-install). This release adds one migration (`core.update_status`) and three optional settings: `UPDATE_CHECK_ENABLED`, `UPDATE_CHECK_REPO`, `UPDATE_CHECK_TOKEN`. Checking is on by default and needs no token.

## [0.6.1] — 2026-08-23

Three bug fixes. No new features, no schema or migration changes.

### Production deploy modes could not start

`Caddyfile.cf` and `Caddyfile.direct` both used a one-line block:

```caddyfile
handle @static { file_server }
```

The Caddyfile grammar wants the first token of a block on the line after `{`, so `frankenphp adapt` rejected both. `docker/entrypoint.sh` hands the file to the parser unmodified, which means `cf_flex`, `cf_full` and `direct` exited on a config parse error — since the very first release. Only `dev` was unaffected, because `Caddyfile.dev` already used the multi-line form, which is why `make up` never showed it.

Both files now also carry a test that hands them to the real parser rather than asserting on their text.

### Switched-off offers still received traffic

`ClickHandler` picked from `flow.target_offers` and resolved the winner with `findById()`; neither looked at `is_active`. Turning an offer off in the admin UI did not stop it receiving visitors, and a malformed `offer_id` in the JSONB reached the `uuid` column and aborted the request with `22P02` rather than being skipped.

The pick now runs against the full candidate list and only the winner is verified, so sticky assignments survive an offer being switched off — narrowing the list first would have moved roughly half the visitors the change never touched. A flow that matched but has nothing routable falls through to the campaign trash mode, so the operator's configured fallback fires. `{offer:X}` references in `trash_url` resolve to active offers only.

### CI was red on every branch

`CurlProxySchemaTest` fetched a host that only resolves on the dev stack, and guarded the failure path with a bare `markTestSkipped()` — not a Pest global, so it raised `Call to undefined function` instead of skipping. The assertion is now deterministic on any runner.

Thanks to @klimenkoalex, who reported and reproduced all three.

## [0.6.0] — 2026-08-05

First tagged release of the public repository.

### Features

**Pixel: pageview-only mode (#2)** — landers that only need entry-source and pageview tracking can now skip rrweb session recording with `?rec=0` (or `data-rec="0"`) on the existing tag:

```html
<script src="https://tds.example/p.js?c=CAMPAIGN&rec=0"></script>
```

Fingerprint and pageview still fire. This is a mode of the one pixel, not a second script — `public/p.js` stays the only build artifact, and no Caddy or CORS change is involved.

**Clicks: entry-source attribution (#3)** — behind a server-side `go.php` redirect a click's own `Referer` is the lander itself, which makes genuine search traffic indistinguishable from direct. The pixel now records the visit's external entry referer on every pageview, and the clicks list can show and filter on it:

- a new **Entry source** column sits next to the raw `Referer` and never replaces it;
- the filter is opt-in — leaving it unset adds no predicate, so existing default views and query plans are unchanged;
- attribution takes the *earliest* external pixel event for the visitor, not the most recent one, which is typically an in-lander navigation that would mask the real source;
- exact `click_id` / `visitor` / `fp_js` lookups bypass the filter entirely, so postback audits always find their row.

**Clicks: per-operator saved default view (#3)** — pin the filters you actually work with as your own default, stored per admin in `core.user_view_prefs`. An explicit query string always wins, so a shared link shows the same rows to whoever opens it; `page`/`sort`/`dir` do not count as filters, so pagination stays inside the saved view.

### Fixes

**Flow filters: country accepts a list (#4)** — the country value input hardcoded `maxlength="2"` for a single ISO code, so choosing the *one of* / *not one of* operator silently truncated typing at the second character and the operator appeared broken. The cap is now conditional on the operator, with the expected format hinted in the placeholder.

### Migrations

Two, both additive and safe to apply online:

- `20260805000001_pixel_events_entry_referer` — adds `stats.pixel_events.entry_referer`
- `20260805000002_user_view_prefs` — creates `core.user_view_prefs`

Entry-source attribution is forward-looking: it reads the column the pixel populates, so clicks recorded before this release have no entry source.

### Verification

Full Pest suite (332 passed, 23 195 assertions) and PHPStan level 6 (no errors) against PostgreSQL 18 on an isolated test database.

## Before the public repository

These versions were tagged privately and never published to GitHub. They are
recorded here for continuity only, and deliberately carry no `## [x.y.z]`
heading: `scripts/publish.sh` reads those headings as the chain of public
release tags, and naming a tag that does not exist on GitHub would send it
looking for a parent commit that was never pushed.

- **v0.4.1** — 2026-05-30 — converted-row highlight in `/admin/clicks` and `/admin/pixel`.
- **v0.4.0** — 2026-04-25 — M4: offers became global (`core.offers.campaign_id` dropped, the campaign↔offer relationship derived from `flows.target_offers`), admin UI redesign, cross-domain pixel test harness.
- **v0.3.0-m3** — 2026-04-25 — M3: pixel, postbacks and the outgoing delivery outbox.
- **v0.2.0-m2** — 2026-04-25 — M2: admin panel, campaigns, offers, flows, filter compiler.
- **v0.1.0-m1** — 2026-04-25 — M1: engine hot path, response schemas, partitioned click stats.
