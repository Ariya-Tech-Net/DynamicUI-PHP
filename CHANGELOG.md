# Changelog

All notable changes to `ariya-tech/dynamic-ui` (the Laravel package).

Format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/); versions
follow [SemVer](https://semver.org/). Tags are **`v`-prefixed** (`v1.1.0-beta.2`).

The frontend counterpart (`@ariyatech/dynamic-ui`, the Nuxt layer) versions
in **lockstep** — the same version number — and its tags are **unprefixed**. The JSON contract they share is
[`NUXT_INTEGRATION.md`](./NUXT_INTEGRATION.md).

---


## [v1.31.2] — 2026-12-26

Public release on GitHub (github.com/Ariya-Tech-Net/DynamicUI-PHP), free for
non-commercial use under the Ariya Tech Non-Commercial License (see `LICENSE`).
No code changed. No Telegram backup bot is built in any more: set your own with
`DYNAMIC_UI_BACKUP_TELEGRAM_TOKEN` / `DYNAMIC_UI_BACKUP_TELEGRAM_CHAT` or on the
Backups settings screen. Links point to GitHub.
Pairs with `@ariyatech/dynamic-ui` 1.31.2.

## [v1.31.1] — 2026-12-21

Pairs with `@ariyatech/dynamic-ui` 1.31.1. No code changed; version alignment — the
frontend fix makes a tree page reload after a move or a delete (`DynamicPageComponent`
now listens to the tree's `refresh` event).

## [v1.31.0] — 2026-12-13

Pairs with `@ariyatech/dynamic-ui` 1.31.0 (no frontend change).

### Added

- **Quick search finds a record by its id.** Besides the searchable text columns, the
  term is matched against the model's primary key when it looks like one: a piece of
  8+ hex characters anywhere in a UUID (Laravel's ordered UUIDs share their leading,
  timestamp block between rows made together, so the tail must work too), or a whole
  number for an integer key. An admin pasting an id out of an address bar or a log
  now gets the row. Eloquent builders only.

## [v1.30.0] — 2026-12-13

Pairs with `@ariyatech/dynamic-ui` 1.30.0.

### Added

- **`TableColumn::maxChars(int)`** — the most characters a text or link cell shows
  before "…" (the full text is its tooltip). Without it the frontend cuts at 50; `0`
  never cuts. Serialised as `max_chars`.

## [v1.29.0] — 2026-12-07

Pairs with `@ariyatech/dynamic-ui` 1.29.0 (no frontend code changed).

### Added

- **A host's own settings on the ui-settings screen** (`NUXT_INTEGRATION.md` §11.13).
  `PlatformSettingsSchema::extend(PlatformSettingsExtension)` adds tabs, or merges
  fields into one of the package's tabs (`theme`, say). The host supplies the fields,
  rules and save; every tab still posts to the package's endpoint, so the screen's
  middleware, `ability` and `ALLOW_EDIT_PLATFORM_SETTING` cover them too. A save of a
  key the host marks as brand answers `refresh: "platform"`. Without an extension the
  payload is unchanged.

## [v1.28.2] — 2026-12-05

No code changed; version alignment with `@ariyatech/dynamic-ui` 1.28.2 (a page's live
refresh is silent: no spinner, no progress bar). `NUXT_INTEGRATION.md` §6.8 says so.

## [v1.28.1] — 2026-12-05

No code changed; version alignment with `@ariyatech/dynamic-ui` 1.28.1, which wraps
long links inside show-page cards. No contract change.

## [v1.28.0] — 2026-12-05

Pairs with `@ariyatech/dynamic-ui` 1.28.0.

### Added

- **`DynamicShow::refreshInterval(?int $seconds)`** (§6.8): the frontend re-fetches
  the show page on that interval while it is visible. Send it only while the record
  is still changing; a page without it stops the polling. New optional key
  `refreshInterval` on the show payload — no change for pages that do not set it.

## [v1.27.2] — 2026-12-02

No code changed; version alignment with `@ariyatech/dynamic-ui` 1.27.2, which keeps
an open select above the form's sticky footer and gives its list a dark scrollbar in
dark mode. No contract change.

## [v1.27.1] — 2026-12-01

No code changed; version alignment with `@ariyatech/dynamic-ui` 1.27.1, which fixes
the height of a switch row (`.dui-switch-row`) so it matches the inputs and selects
beside it. No contract change.

## [v1.27.0] — 2026-11-27

No code changed; version alignment with `@ariyatech/dynamic-ui` 1.27.0, whose date
and date-time inputs now always read dd/mm/yyyy. The contract is unchanged: a
`date` input still sends and receives `yyyy-mm-dd`, so `DynamicInput::date()` and
its validation rules need nothing new.

## [v1.26.1] — 2026-11-22

No package code changed; version alignment with `@ariyatech/dynamic-ui` 1.26.1 (a Nuxt
fix) and the first tagged Flutter renderer, `dynamic_ui` 1.26.1.

### Changed

- The contract-fixture export (`tests/Contract/FixtureExportTest.php`) now also builds an
  edit form with `deleteAction` (§2.19) and a platform with the contact email, phone,
  address and hours (§11.12), so the Flutter renderer is tested against both.

---

## [v1.26.0] — 2026-11-20

Pairs with `@ariyatech/dynamic-ui` 1.26.0 (and the new Flutter renderer, `dynamic_ui` 1.26.0).
Contract: NUXT_INTEGRATION.md §18, §19.

### Added

- **§18 Shared components** documented in the contract (no PHP code: the components read
  shapes the APIs already send). Contract-fixture export test for the Flutter renderer
  (`tests/Contract/FixtureExportTest.php`, `DUI_FIXTURES=<dir>`).

- **Versioned public API** (§19). The platform brand, dynamic pages, the ui-settings admin
  API and the standalone voice route mount under `/api/{version}/…` for every version in
  `dynamic-ui.api.versions` (`/api/platform` → `/api/v1/platform`). The first version keeps
  the existing route names. Responses carry `X-API-Version`.
- **The pre-versioning paths stay** as deprecated aliases (`legacy.*` route names,
  `Deprecation` + `Link: rel="successor-version"`), until `DYNAMIC_UI_API_LEGACY_PATHS=false`.
- **A "Delete" button on edit forms** (§2.19): `DynamicForm::deleteAction($url, $label, $redirectTo)`,
  or `ResourceForm::deleteUrl($model)` (edit forms only). Sent as `deleteAction`; omitted when none.
- **`DynamicPlatform::contactAddress()` / `contactHours()`** (§11.12), filled from the new
  `contact_address` / `contact_hours` settings on the ui-settings General tab. Blank ⇒ absent,
  like the email and phone.
- **`PlatformBrand::extend()`**: a host finishes the §11 payload (a palette from its own
  settings, say) without replacing the route.

---
## [v1.25.1] — 2026-11-16

Pairs with `@ariyatech/dynamic-ui` 1.25.1. **No code changed; version alignment**. The
release keeps the voice-input language menu on screen (frontend only).

---

## [v1.25.0] — 2026-11-14

Pairs with `@ariyatech/dynamic-ui` 1.25.0.

### Added

- **Server status for the dashboard** (`NUXT_INTEGRATION.md` §12.11). A new
  `dashboard.server_status` switch on the ui-settings screen (its own *Dashboard* tab,
  off by default). While it is on, the brand payload carries `serverStatus: { url,
  interval }` and `GET {api_prefix}/ui-settings/server-status`
  (`dynamic-ui.server-status`, behind the screen's middleware) answers with CPU,
  memory, disk, load and uptime read from `/proc` (`Support\ServerStatus`). Switched
  off, it answers `{ "enabled": false }`. Poll interval:
  `DYNAMIC_UI_SERVER_STATUS_INTERVAL` (default 10 s).
- **`ColumnAction` can carry a `method`** (§3.3.4): `linkAction(..., method:
  FormMethods::Post)` or `->method()`. The frontend sends the request and re-fetches the
  table instead of navigating. `GET` and null emit nothing, so existing payloads are
  unchanged.

---

## [v1.24.0] — 2026-11-06

Pairs with `@ariyatech/dynamic-ui` 1.24.0.

### Added

- **Replay protection and server-side switches** (`NUXT_INTEGRATION.md` §17.8, §17.9). A request
  under a client key needs a valid single-use `X-Dui-Stamp`, whose ids are kept in the default
  cache store. `DynamicPlatform::encryption()` and an Encryption tab on the settings screen choose
  what gets encrypted, while a key is set.
- **Hidden API paths** (`NUXT_INTEGRATION.md` §17.5): with an encryption key, the middleware
  restores the method and path sealed in `X-Dui-Route` on `POST /api/_dui` before routing.
- **`DynamicSidebar::preloadPages()`** sends each link's page pointer with the nav, so a
  sidebar click needs no `dynamic-page` request (`NUXT_INTEGRATION.md` §9.6). Opt-in.
- **Optional payload encryption** (ECDH P-256 key agreement, AES-256-GCM, a random IV per
  message), `NUXT_INTEGRATION.md` §17. `php artisan dynamic-ui:encryption-keys` generates a
  pair; set `DYNAMIC_UI_ENCRYPTION_PRIVATE_KEY` to turn it on. Unset, the `EncryptedPayloads`
  middleware is not installed and nothing changes. A cross-origin API with a restricted
  CORS `allowed_headers` must allow `X-Dui-Encrypted`, `X-Dui-Key`, `X-Dui-Auth`, `X-Dui-Route` and `X-Dui-Stamp`. File downloads are sealed for
  clients that opt in. Requests and responses use
  separate AES keys, and a bearer token can travel sealed in `X-Dui-Auth` (§17.4).

---

## [v1.23.9] — 2026-11-01

Pairs with `@ariyatech/dynamic-ui` 1.23.9. **No code changed; version alignment**. The
release stops Android voice dictation from repeating Arabic words (frontend only).

---

## [v1.23.8] — 2026-11-01

Pairs with `@ariyatech/dynamic-ui` 1.23.8. **No code changed; version alignment** — the
release fixes repeated words in browser voice dictation on Android (frontend only).

---

## [v1.23.7] — 2026-10-29

Pairs with `@ariyatech/dynamic-ui` 1.23.7.

### Fixed

- **Quick search and the text filters ignore case on every database.** A bare `LIKE`
  is case-sensitive on MySQL JSON columns (every `*_translations` field compares as
  binary) and on PostgreSQL, so "hello" missed "Hello World". Both sides are now
  lower-cased (`LOWER(col)`, `LOWER(CAST(col AS TEXT))` on PostgreSQL); applies to the
  quick search and to `contains` / `starts_with` / `ends_with` column filters.

---

## [v1.23.6] — 2026-10-29

Pairs with `@ariyatech/dynamic-ui` 1.23.6 (no code changed there; version alignment).

### Added

- **`reply_expected_by`** on the owner's ticket (SLA on, not yet answered, not closed) —
  the first-reply promise an owner sees, as ariya-tech's client area showed it.
- Inbox rows carry the raw **`sla`** state beside `sla_label`.

---

## [v1.23.5] — 2026-10-29

Pairs with `@ariyatech/dynamic-ui` 1.23.5 (no code changed there; version alignment).

### Added

- **Turkish** (`tr`) strings for tickets and voice — ariya-tech runs in Turkish, and
  without them its inbox showed raw `dynamic-ui::tickets.*` keys.
- `dynamic-ui::tickets.new` ("New ticket") in every language, for hosts' create buttons.

---

## [v1.23.4] — 2026-10-29

Pairs with `@ariyatech/dynamic-ui` 1.23.4 (no code changed there; version alignment).

### Added

- **Requester filter on the agent inbox** — a portal's `owner_search` (route name or
  URL answering `?keyword=` with `{data: [{value, text}]}`) turns the requester column
  into a `ticketable_id` select filter, as ariya-tech's own table had. The host supplies
  the search, since only it knows its people's name columns.

---

## [v1.23.3] — 2026-10-29

Pairs with `@ariyatech/dynamic-ui` 1.23.3 (no code changed there; version alignment).

### Fixed

- **A related-record error is reported under the field the client sent.** With a
  `related_aliases` field (`purchase_request_id`), "not found / not yours" came back
  under `related_id` — so a form whose select is `purchase_request_id` showed no error
  at all. It now carries the alias's key.

---

## [v1.23.2] — 2026-10-29

Pairs with `@ariyatech/dynamic-ui` 1.23.2 (no code changed there; version alignment).

### Added

- **Per-portal categories** — a portal's `categories` limits what its users may pick
  (validation and `meta`), e.g. a `warranty` category only the app itself opens.
- The owner store response carries **`redirect_to`** (the portal's `ticket_link`), so a
  server-built create form lands in the thread it just opened (§2.15).

---

## [v1.23.1] — 2026-10-29

Moving a host's own ticket module onto the package by swapping an import. Pairs with
`@ariyatech/dynamic-ui` 1.23.1 (no code changed there; version alignment).

### Added

- The API the ariya-tech apps' own `Ticket` models had: `status_label` /
  `priority_label` / `category_label` / `owner_type_label` accessors,
  `Ticket::statusLabel()` & co., `statusLabelColors()` / `priorityLabelColors()`,
  `statusOptions()` / `priorityOptions()`, and `PRIORITY_*` constants.
- **Owner tables**: `Ticket::table('<owner portal>')` builds the owner's own list (no
  requester, assignee, SLA or inline edits; a thread link, never delete), and the owner
  index answers the §4 filter request with table rows — for customer portals that show
  tickets as a dynamic page.

---

## [v1.23.0] — 2026-10-29

Ticket service levels, satisfaction ratings and a legacy-ticket importer. Pairs with
`@ariyatech/dynamic-ui` 1.23.0. Contract: NUXT_INTEGRATION.md §16.8, §16.9.

### Added

- **SLA** (`tickets.sla`, opt-in) — response / resolution targets per priority;
  deadlines kept by TicketService on open, re-prioritisation before the first reply,
  the first public agent reply, resolution and reopen (`TicketSla`). Agents get an
  `sla` block and an inbox badge column; `dynamic-ui:tickets-sla` (scheduled every
  15 min) fires `TicketSlaBreached` once per breach. Ported from ariya-tech's own
  TicketLifecycle so it can move onto the package without losing it.
- **CSAT** (`tickets.csat`, opt-in) — `TicketRatingRequested` on the first resolution,
  `POST {owner prefix}/{ticket}/rating`, `TicketRated`, a `csat` block and a rating
  column.
- **`dynamic-ui:tickets-import`** — copies a host's legacy `tickets` /
  `ticket_messages` (configured by `tickets.legacy`) into the package tables, ids kept,
  re-runnable, `--drop` only after verification. Replaces the per-app move commands.
- Migration adding the SLA / CSAT columns to `dynamic_ui_tickets`.

---

## [v1.22.1] — 2026-10-28

Pairs with `@ariyatech/dynamic-ui` 1.22.1 (no code changed there; version alignment).

### Fixed

- **Ticket responses no longer fail on a host in Eloquent strict mode.** Naming a
  participant guessed at `first_name` / `last_name` / `email` / `avatar_url`, and with
  `Model::preventAccessingMissingAttributes()` on, every miss threw — so a reply from an
  `Admin` with no `first_name` returned a 500. Only stored columns and accessors are read
  now (`TicketParticipant::attribute()`). Found wiring tickets into online-clinic.

---

## [v1.22.0] — 2026-10-28

Support tickets and voice input. Pairs with `@ariyatech/dynamic-ui` 1.22.0.
Contract: NUXT_INTEGRATION.md §16 (new), §2 (`voice` on an input).

### Added

- **Support tickets** (`dynamic-ui.tickets`, off by default). Polymorphic owner,
  assignee, message author and related record, in the package's own
  `dynamic_ui_tickets` / `dynamic_ui_ticket_messages` (loaded migration, prefixed per
  the package rule). One route group per configured **portal** — `owner` (own tickets:
  open / reply / close) or `agent` (all tickets: reply, internal notes, triage,
  assignment, inline table edits, delete) — each behind its own guard, with `as` to
  keep route names a host's permission system already gates. The agent inbox is a §10
  dynamic page (`TicketPages`, `TicketTable`) at `tickets.page.path`.
  - `TicketService` owns the workflow (owner reply reopens, first agent reply →
    in_progress, internal notes change nothing, a `system` entry per status change)
    and fires `TicketOpened` / `TicketReplied` / `TicketUpdated` after commit.
  - `TicketRelatedResolver` contract (default: config, with `owned_by` so an owner
    can only link their own records).
  - `HasTickets` trait for owner models; `TicketOptions` for labels and badge colours
    keyed by label; strings in en / ar / ku (`dynamic-ui::tickets.*`).
  - Owner portals never receive internal notes — thread, preview or count.
  - `related_aliases` maps a legacy field (`order_id`) onto `related_type` /
    `related_id`, through the same ownership check.
- **Server speech transcription** (`dynamic-ui.voice`): `SpeechTranscriber` contract,
  `google` (Speech-to-Text V2 `chirp_2`, the model Google lists `ckb-IQ` Central
  Kurdish under; service-account JWT minted in-package, no new dependency) and
  `openai` (any OpenAI-compatible `/audio/transcriptions`) drivers. A throttled
  `transcribe` endpoint under every ticket portal, plus an optional standalone one at
  `voice.route` for ordinary forms. Provider errors are logged, never returned.
- **`DynamicInput::voice()`** — `voice: true` / `{languages: [...]}` on a text or
  textarea field; omitted when off.

---

## [v1.21.0] — 2026-10-27

Contact details in the platform payload. Pairs with `@ariyatech/dynamic-ui` 1.21.0.
Contract: NUXT_INTEGRATION.md §11.2, §11.12.

### Added

- **`contactEmail` / `contactPhone` in the §11 platform payload** —
  `DynamicPlatform::contactEmail()` / `contactPhone()`, filled by `PlatformBrand` from the
  ui-settings screen's `contact_email` / `contact_phone`. Those two were editable but
  never reached the frontend; a host had to serve them from an endpoint of its own.
  Trimmed; blank ⇒ absent.

---

## [v1.20.0] — 2026-10-15

Server-selected UI themes and the ui-settings rename, quick search and "show all" for
tables, field hints / prefixes / card-picker selects, `HasAvatar`, and the eager icon list.
Pairs with `@ariyatech/dynamic-ui` 1.20.0. Contract: NUXT_INTEGRATION.md §2.1, §2.2, §3.3,
§3.8, §3.9, §4, §11.2, §11.11.

### Added

- **Kurdish (Sorani) translations** for the package's own strings — the settings screen,
  the UI theme names and descriptions, the backup screen, presence labels and the
  "Translate" fill action. A Kurdish panel showed them in English before.
- **`LucideIcons::EAGER` and `->isEager()`** — the 50 icon names the frontend (1.20.0)
  bundles and draws instantly; every other case is lazy-loaded on first use. Prefer an
  eager name in the sidebar and row actions, which are on every screen.
- **`DynamicTable::quickSearch()`** (and `ResourceTable::quickSearch()`) — a search box in
  the frontend's page header (§3.9). `TableFilter` matches `search` with an escaped
  `LIKE %term%`, OR-ed across the searchable text columns in its own where-group, so it
  ANDs with column filters. Ignored by tables that did not opt in.
- **`ColumnAction::tooltip()`** — hover text for an icon-only row action.
- **`DynamicInput::helper()`, `prefix()`, `suffix()`** (§2.1) — a hint under the field and
  fixed text inside the box ("USD", "kg"); display only, omitted when unset.
- **`SelectInput::display()` / `cards()`** and `SelectInputValue`'s `description` (§2.2) —
  draw a single static choice as cards. The settings screen's UI-theme select uses
  `display('ui-theme')`, with a one-line description per theme (en / ar).
- **`AriyaTech\DynamicUI\Concerns\HasAvatar`** — uploaded avatar URL, or a self-contained
  SVG initials avatar on the platform's colour: the ui-settings palette, then the new
  `dynamic-ui.avatar_color` (`DYNAMIC_UI_AVATAR_COLOR`), then the default panel indigo.
  The colour is hex-validated before it reaches the SVG. Moved here from otlub.
- `PlatformBrand::primaryColor()` — the picked palette's primary, without building the
  whole platform payload.
- **`DynamicPlatform::uiTheme()`** and the `uiTheme` key in the §11 payload — the
  component look (`vibrant`, `soft`, `minimal`, `material`, `laravel`, `shadcn`, `fluent`;
  `DynamicPlatform::UI_THEMES`). An unknown slug is dropped, so the frontend keeps its
  default look.
- **An "Interface style" select on the settings screen** (`theme.ui`, Theme tab), served
  by `PlatformBrand` as `uiTheme`. Saving it answers `refresh: "platform"`, so the panel
  repaints without a reload. Labels translated in `en` / `ar`.
- A schema `select` may name its empty option's lang key (`empty`) and a lang array for
  its labels (`options_lang`).
- **`DynamicTable::allowShowAll(int $limit = 1000)`** (and `ResourceTable::showAllLimit()`)
  — offers "All" in the frontend's rows-per-page select (§3.8). Emits `showAllLimit`;
  `TableFilter` then accepts `per_page: 0` and serves up to `$limit` rows per page. Off by
  default. A `0` from a table that did not opt in is now the default page of 20 instead of
  `paginate(0)` (which fell back to the model's per-page).

### Changed

- **Textarea and text-editor fields span the full row by default** (`colSpan: 2`) unless
  the schema set a width with `->colSpan()`.
- **The settings screen's URLs moved from `platform-settings` to `ui-settings`:**
  `GET {api_prefix}/ui-settings/form`, `PUT|POST {api_prefix}/ui-settings`, and the
  frontend path / dynamic-page resolver `/ui-settings`. Route NAMES, the
  `dynamic-ui.platform_settings` config key, the env names and the table are unchanged,
  and a host that set `DYNAMIC_UI_PLATFORM_SETTINGS_PATH` keeps its own path. The public
  brand endpoint stays `/api/platform`.
- `PlatformSettingsWriter`'s safety net now checks every `select` against its own
  options, not just the colour preset.

### Fixed

- **The settings screen's Theme tab could not be saved** unless both selects were set:
  `SelectInput` is required by default, so the browser refused to submit while either
  sat on its "default" option. The settings selects are now `->optional()`.

## [v1.19.0] — 2026-10-04

**Minor.** Pairs with `@ariyatech/dynamic-ui` **1.19.0** (fill actions in the form's title row).

### Added

- **`DynamicForm::fillAction()` + `FormFillAction`** — a button beside the submit that
  sends the current values to an endpoint and fills the form with its answer, without
  saving (NUXT_INTEGRATION.md §2.18). `FormFillAction::translate($url)` carries the
  package's own "Translate" label (`lang/{en,ar}/form.php`) and the Languages icon.
  Serialized as `fillActions`, omitted when empty. Covered by `FormFillActionTest`.

### Changed

- `NUXT_INTEGRATION.md` §13.3: the error page's copy keys are `ui.error_page.*` (mirrors
  the Nuxt layer's fix).

---

## [v1.18.1] — 2026-09-30

**No code changed; version alignment** with `@ariyatech/dynamic-ui` 1.18.1, which fixes
the presence dot (`->onlineStatus()`) not rendering on a `has_action` column — the usual
host for it, a name that links to its show page.

---

## [v1.18.0] — 2026-09-30

**No code changed; version alignment** with `@ariyatech/dynamic-ui` 1.18.0, whose
`pageResolveUrl`/`platformUrl` lost their defaults — unset now means the frontend
never calls them. `dynamic-ui.pages.route` and `dynamic-ui.platform.public_route` keep
their Laravel defaults; a host serving them must now set the matching
`NUXT_PUBLIC_DYNAMIC_UI_*` env var on the Nuxt side.

### Changed

- `NUXT_INTEGRATION.md` §10/§11 and the wiki re-synced with the Nuxt copy (they had
  drifted since 1.16.0's in-place error page).

---

## [v1.17.0] — 2026-09-30

**Minor.** Pairs with `@ariyatech/dynamic-ui` (the `<OnlineStatusDot>` renderer).

### Added

- **`->onlineStatus()` — a presence dot beside a value**, the way `->image()`
  adds an avatar: on `TableColumn` (`->onlineStatus('online_status')`, a row
  key — the dot sits on the avatar's corner), `ShowColumn` (a row key),
  `ShowField` and `DynamicShow` (the value itself — the header dot sits on the
  page avatar). A pinging green (online) / yellow (away) / red (busy) dot, or a
  still gray one (offline). New `OnlineStatus` enum with `fromValue()`
  (booleans, `1`/`0`, `idle`/`dnd`), `fromLastSeen($time, $onlineMinutes = 5,
  $awayMinutes = 30)` and translated `labels()` (`lang/{en,ar}/status.php`),
  sent as `status_labels`; pass `$labels` to override some. NUXT_INTEGRATION.md
  §6.0.1.

## [v1.16.1] — 2026-09-28

**Patch.** No code changed here; version alignment only. Pairs with
`@ariyatech/dynamic-ui` **1.16.1**, which drops `<DynamicErrorPage>`'s `logo` prop.

---

## [v1.16.0] — 2026-09-28

**Minor.** No code changed here; version alignment only. Pairs with
`@ariyatech/dynamic-ui` **1.16.0**, which stops a failed dynamic-page resolve from
tearing down the whole app (renders `<DynamicErrorPage>` in place instead of a fatal
`error.vue` takeover) and gives that error page a clearer logo/icon treatment.

---

## [v1.15.1] — 2026-09-28

**Patch.** Pairs with `@ariyatech/dynamic-ui` **1.15.1**.

### Fixed

- **A non-required field omits `required` again, as documented.** `DynamicInput::toArray()`
  said it did — and `NUXT_INTEGRATION.md` §2 promises it ("OMITTED when false") — but the
  code emitted `'required' => false` unconditionally. The key now appears only when the
  field is required. The frontend tests `required` for truthiness only, so rendering is
  unchanged; what changes is the payload, which any host test asserting the documented
  shape (e.g. a repeatable built from `->optional()` inputs) was catching. Covered by
  `FalsyValueTest::a_non_required_field_omits_required`.

---

## [v1.15.0] — 2026-09-27

**Minor.** Pairs with `@ariyatech/dynamic-ui` **1.15.0**, which renders it.

### Added

- **`TableColumn::image($key, editable: true)`** — the avatar beside a value is an
  upload target, emitted as `image_editable: true` (§3.6). Replaces the pattern of a
  separate `imageCell()` column repeating the picture just so it could be changed:

      TableColumn::text('name', $label)->image('profile_url', editable: true)

  The upload arrives at `editableUrl` as `column = profile_url`, exactly as from an
  editable image cell, so the endpoint needs no change. The flag is omitted when
  false. The contract doc's copies are re-mirrored.

---

## [v1.14.0] — 2026-09-26

**Minor.** Pairs with `@ariyatech/dynamic-ui` **1.14.0** (which fixes 404s reaching
Sentry and the error page's unpadded buttons). No payload shape changed.

### Added

- **A platform settings screen, on with one env flag.** Set
  `ALLOW_EDIT_PLATFORM_SETTING=true` and the package registers the admin form
  and save endpoints, the unauthenticated §11 brand endpoint (`/api/platform`),
  a §10 dynamic-page resolver for `/platform-settings`, and a link in the panel
  sidebar's Settings group. Settings are stored in a new
  `dynamic_ui_platform_settings` table (loaded, not published). Off by default,
  and an install that never sets the flag gains no route, resolver or link.
  Anything the host already defines — a resolver for the same path, a sidebar
  link to it, its own `/api/platform` — wins. README Part 7.
- `DynamicSidebar::withoutPlatformSettings()` to keep the automatic link off one
  sidebar.

---

## [v1.13.1] — 2026-09-23

**Patch, frontend-only.** No backend changes. Holds the lockstep with
`@ariyatech/dynamic-ui` **1.13.1**, which fixes a bug that made 1.13.0's
custom-component registry render nothing.

Nothing here was involved: `CustomComponentInput` (§2.13) and `CustomSection`
(§6.2) were sending the right names all along — the frontend was failing to
reach the code that looked them up.

---

## [v1.13.0] — 2026-09-23

**Minor, frontend-only.** No backend changes. Released to hold the lockstep with
`@ariyatech/dynamic-ui` **1.13.0**, which adds a registry for the custom
components a schema declares.

Nothing here needed to change: `CustomComponentInput` (§2.13) and
`CustomSection` (§6.2) already send a `component` NAME, and the name is exactly
what the frontend now looks up. That is the contract doing its job — the backend
says what it wants rendered, the frontend decides how.

Upgrade both halves together; the version numbers are the pairing.

---

## [v1.12.0] — 2026-09-22

**Minor.** The Telegram database backup becomes admin-controlled. Pairs with `@ariyatech/dynamic-ui` **1.12.0**.

The bot, when it runs, how much history stays in the chat, and whether the
archive is encrypted are settings now, not a deploy.

### Added

- **`dynamic_ui_backup_settings` and `dynamic_ui_backup_messages`** — the first
  database state this package has ever owned. Prefixed `dynamic_ui_` because a
  table called `backup_settings` in someone else's database is a collision
  waiting to happen. Loaded with `loadMigrationsFrom()`, and publishable under
  the `dynamic-ui-migrations` tag for anyone who reviews migrations before
  running them.
- **`BackupSetting`** — one nullable row, read as `row ?? config` throughout.
  `current()` never returns null and never throws: it is reached from the
  service provider, which runs during the very `migrate` that creates its table
  and during `config:cache` on a box with no database, so a missing table
  degrades to the config fallback instead of breaking boot.
- **`BackupMessage`** — every document the bot has sent. Telegram has no "list
  my messages" API, so an id that is not recorded here can never be deleted
  again; this table is the only thing between "keep the last 3" and a chat that
  grows forever.
- **`BackupSettingsForm`** (`Schemas\Backup`) and **`BackupSettingsWriter`**
  (`Support`) — the screen and its save half. The host owns the route and
  points the form at its own controller; the package owns the two rules that
  are easy to get wrong (below).
- **`lang/{en,ar}/backup.php`**, registered under `dynamic-ui::` and
  publishable as `dynamic-ui-lang`. The package's first translations.
- **`dynamic-ui.backup.times` / `.keep_last` / `.zip_password`** config fallbacks.

### Changed

- **The schedule is derived from explicit TIMES.** The admin lists when to send
  — `2:30 am`, `7:00 pm`, `8pm` — rather than how many times a day. A clinic
  knows when it is quiet, and an evenly-spread count drops a dump into the
  middle of the morning. `24h`, `7:00 pm` and `8pm` all parse to `H:i`.
- **Times are grouped by minute into one cron expression each.** A cron has a
  single minute field, so `02:30` and `19:00` cannot share one; the common
  all-on-the-hour case still collapses to a single `0 19,20 * * *`. The provider
  registers one scheduled command per expression.
- **The archive can be AES-256 encrypted** with an admin-set password. Without
  one, a dump sitting in a Telegram chat is a plaintext copy of the database to
  everyone in that chat — including anyone added later.
- Setting a password **forces compression**, since the encryption lives in the
  ZIP container. If this PHP cannot encrypt (no ext-zip, or libzip < 1.2) the
  command **fails** rather than sending the dump unprotected — a silent fallback
  to `.sql.gz` would put an unencrypted database in a chat the admin believed
  was safe. The result is checked rather than assumed, because
  `setEncryptionName()` returns false on an old libzip and closing anyway writes
  a perfectly readable archive.
- An install with no `times` keeps the slot from its configured cron, rather
  than jumping to a package default.
- **`scheduleBackup()` reads its settings inside `booted()`.** They live in the
  database now, and this runs on every console command.
- The command reads the settings row first and config second, records the
  message id it sent, then prunes past `keep_last`.

### Notes

- **Nothing changes for an existing install.** Every column is nullable, every
  read falls back to config, and `keep_last` defaults to `0` = keep everything.
  Pruning deletes from a chat the package does not own, so it is opt-in.
- **A blank token or password means "keep the stored one."** The form never
  echoes a secret back, so "unchanged" and "cleared" look identical on the wire
  — and editing the chat id should not silently strip the encryption off every
  future dump. Clearing either is explicit: submit `-`.
- **`times` is not named after its accessor.** The model exposes `sendTimes()`,
  because Eloquent falls through to a method matching an absent attribute and
  tries to treat it as a relation — and `times` IS absent on the empty model
  `current()` returns for any install that has never opened the screen. A
  `times()` method would have thrown on exactly the default path.
- Pruning is best effort. It runs after a successful upload, and failing to
  tidy an old message never fails the backup. A message Telegram reports as
  already gone drops its row, so a dead id is not retried forever.

---

## [v1.11.0] — 2026-09-22

**Minor.** Ten named theme presets, a fourth theme colour, and a response flag that tells
the frontend what to re-fetch. Pairs with `@ariyatech/dynamic-ui` **1.11.0**.

### Added

- **Ten named theme presets, each setting all FOUR colours in both modes** (§11.8).

  A preset was three shades; it is now four — primary, light, deep and the new
  `secondary` accent — because picking "Light Blue" should finish the job rather than
  leave an operator to choose three more hexes that go with it.

  Presets also carry a LABEL now: `DynamicTheme::presetOptions()` answers
  `['light-blue' => 'Light Blue', …]`, which is what a settings picker renders. Slug and
  label are separate so a display name can change without migrating a settings column —
  `emerald` reads as "Forest Green" and every tenant that stored it keeps working.

  The eight v1.10.0 slugs are **unchanged**. They gained labels and a fourth colour;
  `light-blue` and `crimson` are the two additions that bring the set to ten. Renaming a
  slug would silently un-brand any tenant who had picked it, which is why the labels
  moved and the keys did not.

  `DynamicTheme::presetSwatch($slug)` returns a label plus the four light hexes, for
  drawing a swatch in a picker without instantiating the theme.

- **`DynamicTheme::secondary()` — the accent beside the brand** (§11.4). Optional and
  omitted when unset, like every other shade, because the frontend chains
  `--dui-secondary` through to the PRIMARY when it is undefined: an app that never set an
  accent should look monochrome-branded rather than sprouting a second hue.

- **`Concerns\RefreshesApp` + `enums\AppRefresh` — a `refresh` flag on any response**
  (§15).

  Some mutations change things outside the screen that made them. An admin saving the
  theme has just changed the brand every page paints with, and the response that says
  "saved" is the only moment the frontend can know — without a flag they keep seeing the
  old logo until they happen to reload, which reads as the save not having worked.

  ```php
  return $this->jsonResponse($this->withRefresh(['message' => __('Saved')], AppRefresh::Platform));
  ```

  Three targets: `platform` (one cheap public request, repaints in place), `session` (the
  user and the sidebar), `app` (a full reload). Prefer the narrowest that works — `app`
  discards every store, every open modal and any unsaved input.

  A trait on the RESPONSE rather than a property of a form or a table: whether a save
  needs the brand re-fetched depends on what was saved, not on what the screen looks
  like, and the schema has no way to know. Going through the enum matters because the
  frontend validates the value against a known list and ignores anything else — correct
  for a payload a client controls, and a terrible way to find a typo.

---

## [v1.10.0] — 2026-09-21

**Minor.** Server-composed dashboards and a brandable dark mode. Pairs with
`@ariyatech/dynamic-ui` **1.10.0**.

### Added

- **`DynamicDashboard` (§12) — describe a dashboard in PHP.** The one screen every panel
  had to hand-write is now an ordinary schema object: KPI tiles plus a 12-column widget
  grid, rendered by one frontend component. `DynamicPage::dashboard($dashboard)` serves
  it from a §10 resolver, so **adding a chart is a backend change**.

  ```php
  DynamicDashboard::make(trans('dashboard.title'))
      ->greeting(trans('dashboard.welcome', ['name' => $user->name]))
      ->stats(
          StatCard::make('today', trans('dashboard.today'), $today)
              ->icon(LucideIcons::CalendarClock)->color(BadgeColor::Blue)->trend(12.5),
      )
      ->widgets(
          ChartWidget::area($months)->title('Revenue')
              ->series(ChartSeries::make('2026', $revenue))->twoThirds(),
          ChartWidget::donut()->title('By status')->slices(...$statuses)->third(),
      )
      ->refreshEvery(30);
  ```

  New models under `Models/Dashboard/`: `DynamicDashboard`, `StatCard`,
  `DashboardWidget` (abstract), `ChartWidget`, `ChartSeries`, `ChartSlice`,
  `ListWidget`, `ListWidgetItem`, `TableWidget`, `HtmlWidget`, `CalendarWidget`,
  `CalendarResource`, `CalendarEvent`, `AvailabilityWindow`. New enums `ChartType` and
  `WidgetWidth`; new `DynamicPageType::Dashboard`.

  Three deliberate reuses rather than new dialects. `TableWidget` wraps a
  `Show\Sections\TableSection`, so a dashboard table sends the payload a show page's
  table tab already sends and the frontend renders it with the same component — badge
  columns, money cells, row tints and remote sorting all work on day one and cannot
  drift between the two screens. `StatCard` colours reuse `BadgeColor` rather than
  duplicating sixteen hues that could only diverge from it. `CalendarWidget` is named
  for resources and events, not doctors and appointments, so the second use case does
  not have to fork it.

  `DashboardWidget::toArray()` is final-shaped: a subclass fills `content()` and the
  frame merges over it — so a new widget type cannot accidentally drop its `width` and
  land as a full-width untitled card.

  The zero-value rule matters more here than anywhere else in the package, and the new
  tests pin it: a stat of 0, a slice of 0 and Sunday's `dayOfWeek` of 0 are exactly the
  values a bare `array_filter()` deletes, and deleting them is invisible in a payload
  and very visible on the screen.

- **`DynamicTheme::preset()` / `::PRESETS` / `::presetNames()` (§11.8).** Eight presets,
  each carrying **both** modes' shades — which is what separates a preset from a tenant
  who picked one colour: a mid-tone brand chosen to read on white panels is usually too
  dark to read on a near-black one, and the stylesheet can chain a light brand into dark
  mode but cannot lighten it.

  `panel` is the frontend's default when a platform response carries no colours. An
  unknown name returns an **empty** theme rather than throwing — a preset name normally
  arrives from a settings row, and a typo there must not 500 the public branding
  endpoint.

  The hexes are duplicated in the frontend (`core/utils/themePresets.ts`) on purpose: a
  settings screen that offers a picker needs them to draw the swatches. Change them in
  both.

- **`Schemas\ResourceForm` / `ResourceShow` / `ResourceTable` — base classes for the
  three resource screens** (`README.md` Part 5).

  Every `getDynamicForm(?Model $m)` in every host app opened with the same eight
  lines: a ternary for the submit URL, a ternary for the title, a ternary for the
  button label, the method, the redirect. Five of them were about `$m` being null and
  none of them were about the resource — and being re-derived per resource is exactly
  why they drifted: a form that forgot `->actionButton()`, one that POSTed an update
  to the create route, one that set `redirectTo` on create and not on edit.

  A subclass now implements `fields()` + `submitUrl()` (form), `title()` +
  `sections()` (show), or `columns()` (table); everything else is a hook with a
  default. The emitted JSON is byte-identical, so this is a factoring rather than a
  second way to describe a screen.

  Three decisions worth knowing. `build()` is **final** on all three — the failure
  mode of this kind of base class is a subclass that reimplements the assembly and
  silently stops applying a hook, so the hooks are the extension surface and the
  assembly is not. `$model` is **`mixed`**, not `?Model`, because a form is routinely
  built from something that is not a model (a settings array, a DTO) and nothing in
  the base class calls a model method. And `ResourceShow` **throws** when a subclass
  implements both `tabs()` and `sections()`, because picking a winner would make half
  the page vanish with no signal, and the cause is almost always a half-finished
  rename.

  `ResourceTable` is not a replacement for `SearchableModel::table()`, which is still
  right for a table a model owns. It is for the case a static method handles badly:
  a table whose shape depends on **who is asking**, since a static method has no
  constructor to take the guard.

  Each also has `page()`, which makes a §10 resolver one line per screen.

- **`Schemas\ResourcePages` — the four §10 entry points**, promoted out of the host
  apps that had all written it. `index` / `create` / `edit` / `show`: find the record
  or return null, build the schema, wrap it in the matching `DynamicPage`, hang the
  title, icon and layout on it. Hand it a `ResourceTable` / `ResourceForm` /
  `ResourceShow` and it wires itself; a host built on repository methods overrides
  `tableSchema()` / `formSchema()` / `detailSchema()` instead.

  It exists because the two details that are easy to get wrong here are the two that
  are invisible when wrong: a missing record must return **null** (the frontend then
  renders its own 404, where an empty show page looks like a record with no data), and
  a `TabbedForm` must not be wrapped as a `form` — that descriptor renders a blank
  screen, because the payload has `tabs` where the renderer wants `inputs`.

  The show hook is `detailSchema()`, not `showSchema()`. Hosts already have the latter
  with a narrower `Model` parameter, and PHP forbids narrowing a `mixed` override — so
  reusing the name would fatal them at boot, on upgrade. Unlike the other three,
  nothing here is `final`: a resolver entry point legitimately diverges (a tree index
  that appends `?per_page=0`, a show needing a second query), where a schema builder
  does not.

- **`DashboardWidget::span(int)` — an explicit 1-12 column width** (§12.2), for the
  splits the six named fractions cannot express: a 5/7 row, three 4s under a 12. The
  fractions stay the default because they survive a breakpoint change and a count does
  not — the frontend has to halve it for tablet.

  Named `span()` and not `columns()` because `TableWidget::columns()` is already the
  table's column list, and one name meaning "how wide is this card" on five widgets and
  "what is in this table" on the sixth is an overload only ever discovered by a fatal.

  Out of range is **clamped**, not rejected: the frontend maps a count to a literal
  Tailwind class, so a `0` or a `13` has no class and the widget would quietly fall
  back to full width, breaking the row it was meant to share.

- **`DynamicPlatform::iconDark()` / `::faviconDark()` (§11.9).** A dark-mode logo and
  favicon. Fields rather than something derived, because a colour can be chained from
  light to dark by the stylesheet and a raster logo cannot — a wordmark exported as dark
  ink on transparent is simply invisible on a near-black sidebar. Absent ⇒ the light
  asset is used in both modes.

### Changed

- `DynamicPage::html()`'s docblock no longer suggests it for a dashboard. It predates
  §12, and using it there means hand-rendering what the dashboard contract describes as
  data.

---

## [v1.9.2] — 2026-09-17

**Patch.** One addition, and the backend half of three frontend fixes. Pairs with
`@ariyatech/dynamic-ui` **1.9.2**.

### Added

- **`TableColumn::imageCell($search_key, $display_name = null, $image_key = null)`** — a
  column whose **cell is a picture**. Click to view it full size; chain `->editable()`
  and clicking uploads a replacement in place, to the table's `editableUrl`, as
  `multipart/form-data` (§3.6). It emits `display_type: "image"` with `type` left
  `String`, so the column keeps an ordinary filter control.

  It exists because the obvious spelling was the wrong one. `->image($key)` hangs a small
  avatar **beside a text cell** — a name column with a face next to it — and leaves the
  cell text, so `TableColumn::text('avatar')->image('avatar')->editable()` reads exactly
  like "an editable image column" and produces a text box over the URL plus a thumbnail
  that ignores clicks, because the upload editor dispatches on `display_type` and that
  never changed. The two now cross-reference each other in their docblocks, §3.6 names the
  trap outright, and `tests/Serialization/ImageColumnTest.php` pins the difference so
  neither drifts into the other.

### Changed

- **§3.1.2 Row colour (`_row_color`) — written down for the first time.** A *row* of a
  searchable table may carry a reserved `_row_color` hex and be tinted with it. The
  frontend has rendered it since 1.1.4 and the contract never mentioned it; only the
  show-page `TableSection::ROW_COLOR_KEY` was documented. Validated (`#rgb` / `#rrggbb`)
  before it reaches a style attribute, as every server-supplied colour in this package is.

- **§3.1 — a `toggle` may answer with the row.** The cell POSTs `{ "value": <new> }` to
  its `linkAddress`; returning `{ "row": { … } }` now has the whole row **merged over the
  one on screen**, exactly as an inline edit's response already was (§3.5). That is what
  lets `_row_color` follow the switch that changed it — blocking a user re-tints their row
  on the same request rather than at the next refetch. Returning only a `message` is still
  valid and still moves the switch.

- **§10.3 — a failed page resolve keeps its status.** Any `400`–`599` now reaches the
  frontend's error page unchanged (`401`, `403`, `419`, `422`, `429`, `503`, …) instead of
  being flattened to `502`. This
  is a frontend fix with a backend consequence worth knowing: because the resolver sits
  behind the same auth middleware as the pages it describes, answering `401` on an expired
  session is now what makes the host redirect to sign-in. Keep answering `404` (or
  `{"page": null}`) for "no page here" — that distinction is unchanged.

- **The `Releasing` wiki page still said the two repos are "versioned independently".**
  Lockstep replaced that on 2026-09-16 everywhere except the wiki — the one page someone
  reads *while* releasing. Corrected in both copies, along with the push commands (branch
  and tag as separate pushes) and the claim that neither package has a test suite.

- **§11.2 — expect `/api/platform` once per app start, from the browser too.** The
  frontend now re-validates the brand on every app start rather than trusting the SSR
  payload, which a CDN or an `swr` route rule can serve long after it was rendered. The
  endpoint is public and cacheable by design (§11.1), so cache it as hard as you like —
  just do not assume exactly one request per visitor.

---

## [v1.9.1] — 2026-09-16

**Patch.** Docs only; no code changed. Pairs with `@ariyatech/dynamic-ui` **1.9.1**.

### Changed

- **§9.6 "Frontend wiring": the session endpoint is `GET /api/profile`, fixed.** The
  frontend removed the `dynamicUi.sessionUrl` runtime-config knob that paragraph
  described (see the Nuxt **1.9.1** entry): the session is one route on the app's own
  API rather than a per-deploy address, and a host answering it elsewhere overrides the
  layout instead of retargeting a config key.

  **Nothing about the payload changed** — still `{ user, sidebar }` from one request,
  for the same reason as ever: the nav *is* the permission set, so splitting it from the
  session gives two answers that can disagree. Backends need no change.
- **`EXAMPLES.md` §8.8** no longer names the profile route by the removed config key.

## [v1.9.0] — 2026-09-16

**Minor.** Additive; nothing removed. Pairs with `@ariyatech/dynamic-ui` **1.9.0**.

### Added

- **Server-driven platform branding** — name, icon, favicon and brand colours, from one
  **public** endpoint (`NUXT_INTEGRATION.md` §11). Until now branding was host CSS plus
  hard-coded props, fixed at deploy, so one deployment could only ever be one brand.

  - **Public and unauthenticated on purpose.** The login screen has to be branded
    *before* a session exists, and branding is per-TENANT where the session (§9.6) is
    per-USER — which also makes this response cacheable in a way session data never is.
    §9.6 now says explicitly that branding does not ride the session request, and why.
  - **The fallback was already there; this only had to not break it.**
    `assets/css/_theme.css` never *sets* a `--dui-*` hook, it only reads one, so an
    undefined hook falls through to the built-in palette. The work was therefore to emit
    a declaration for a shade that arrived and **nothing at all** for one that did not —
    because `--dui-primary: ;` is *not* equivalent to undefined: an empty custom
    property makes `var()` substitute empty, the declaration goes invalid at
    computed-value time, and the colour resolves to `unset` rather than to the fallback.
  - **One hex per shade**, mapped to the two representations the stylesheet needs: RGB
    channels for `--dui-primary*` (so `bg-primary/10` works — a hex there produces no
    colour at all) and the hex itself for `--dui-svg-primary` / `--dui-color-primary*`.
  - **A light brand themes both modes.** Each `.dark` rule chains
    `--dui-dark-primary` → `--dui-primary` → the fallback, so `theme.dark` is only for
    where dark mode should genuinely differ.
  - **Validated, not trusted.** Colours must be `#rgb`/`#rrggbb` — `red`, `#ff`, a
    `javascript:` URL and an attempted `}` CSS escape are all dropped to the fallback
    rather than emitted. `icon`/`favicon` go through the same `src` rule as a schema
    `icon` (§6.0), so a protocol-relative `//host/x.png` is rejected.
  - **Precedence:** `sidebar.brandName`/`sidebar.logo` stay authoritative where present
    — one app can serve an admin panel and a customer portal with different names — with
    the platform values as the tenant-wide default beneath, and the host's own props
    below that.

  Backend pieces: `Models/Platform/DynamicPlatform` and `Models/Platform/DynamicTheme`
  (fluent, `toArray()` filtered on `!== null`), and `EXAMPLES.md` §8.9 — a public
  `PlatformController` + `PlatformService` reading the tenant's settings row, following
  the Service/Repository rule.

  - `deep()` is the darker **shade**; `dark()` takes a whole theme for dark **mode**.
    Named apart deliberately — `dark()` for both would be the kind of ambiguity that
    ships the wrong colour.
  - **Leave a shade `null`, never `''`.** `toArray()` filters on `!== null`, so a null
    column omits the key and the frontend's fallback resolves; an empty string would be
    sent, and would theme nothing.

### Tests

- `tests/Serialization/DynamicPlatformTest.php` — six cases, written alongside the
  feature rather than after it. The one that matters most: **`#000000` survives**. It is
  an ordinary brand colour and is not falsy-safe, so a bare `array_filter()` would drop
  it and a black-branded tenant would silently render in the built-in gold. Suite is now
  17 tests / 45 assertions.

## [v1.8.2] — 2026-09-16

**Patch.** Three serialisation bugs, and the test suite that caught them. No API change.

### Fixed

- **A select option valued `"0"` shipped with no value.** `SelectInputValue::toArray()`
  used bare `array_filter()`, which drops every **falsy** value — `0`, `'0'`, `''`,
  `false`, `[]` — not just `null`. So `new SelectInputValue('0', 'Inactive')` serialised
  as `{"text":"Inactive"}`: the first case of every status enum, shipped without a value.
  An option *labelled* `"0"` (a quantity, a floor, a rating) lost its `text` the same
  way. Nothing raised; the JSON was well-formed with the data quietly missing.

- **A select field lost its current value when that value was `"0"`.** Worse in kind:
  `SelectInput::toArray()` wrapped `array_merge(parent::toArray(), …)` in the same bare
  filter, so it re-filtered the **inherited** payload — overruling what
  `DynamicInput::toArray()` had deliberately chosen to always emit. An edit form for a
  row with `status = 0` therefore reopened with **nothing selected**, over a row that
  plainly had a value. `required: false` and an empty placeholder went the same way.
  The filter now applies to this class's own keys only; the base class decides what the
  base class emits.

- **`AllowedValuesSelectInput::toArray()`** filtered the same way. No payload it
  realistically produces was affected — `type` is never falsy and the rest are nullable
  — but it is one line from the same class of bug, so it now matches.

Six other bare `array_filter()` calls are left alone **on purpose**: they build
validation-rule lists (`RatingInput`, `TagsInput`, `ColorInput`, `ListInput`,
`SelectInput`'s rule branches), where dropping an empty rule is exactly the intent.

### Added

- **A test suite** — `composer install && composer test`. PHPUnit 11 +
  orchestra/testbench, in `tests/Serialization`, plus `require-dev`, `autoload-dev`,
  `phpunit.xml` and a `test` script. The package had none; `php -l` was the only gate,
  and lint cannot see that a key went missing.
  - It is deliberately narrow: it asserts what each model class **emits** from
    `toArray()`. That is the package's entire public surface — it builds JSON and
    nothing else — and serialisation is precisely where a silent defect hides.
  - The three fixes above were written as **failing tests first** (4 failed, 7 passed on
    the unfixed code), so the suite is known to catch the thing it claims to.
  - The 7 that passed are regression guards on the classes that already filtered
    correctly — `ShowField` keeps a `0` and a `false`, `TableColumn` keeps its false
    flags, `DynamicInput` keeps a `0` value.
  - Testbench rather than hand-written stubs: the builders reach for `config()`,
    `route()`, `trans()` and `collect()` throughout, and a stub that behaves *almost*
    like the framework is worse than no test.

### Notes

- **The two repos release in lockstep from now on.** The version NUMBERS always match;
  only the tag PREFIX differs (`v1.8.2` here, `1.8.2` there). A change to either half
  means a release of both, even when one has no code change. Recorded in `CLAUDE.md`
  and the `release` skill; the earlier "versions independently" wording is gone.
- `CLAUDE.md` now states the falsy-value rule: filter on `fn ($v) => $v !== null`, and
  where a key *should* vanish when empty, say so at the key (`$this->options ?: null`)
  so the intent is visible rather than implied.

## [v1.8.1] — 2026-09-16

**Patch.** A safety net for the v1.8.0 upgrade. No behaviour change, and nothing at all
happens in production.

### Added

- **A debug-only warning for a table whose rows cannot reach their show page.** v1.8.0
  stopped `generateActions()` emitting a show button, on the basis that the row's
  primary cell links there instead (§3.3.2) — so a table that never linked its primary
  column now has **no route to its detail page**, and the failure is silent: the rows
  render, the buttons render, the page is just unreachable. That is a QA-weeks-later
  bug, so the schema now says so when it is built.
  - The signal is already in the schema: a linked primary column carries `has_action`
    **and** a `search_key` (a real data column that happens to render as a link), while
    a pure actions column has `has_action` and no `search_key`. "Has an actions column,
    has no linked column" is exactly the broken shape.
  - Gated on **`app.debug`**, deliberately *not* on `DevMode` — that is a `dev-mode`
    request HEADER which reshapes the payload for Postman, so a warning behind it would
    only ever reach someone who already went looking.
  - Logs **once per table shape per process**: `table()` runs on every index request,
    and a dynamic page can resolve several tables in one.
  - It errs toward silence. A table whose only linked column is *relational* reads as
    fine, because the schema cannot tell "links to its own show page" from "links to a
    related one" — a missed hint beats a false alarm on every table that legitimately
    has no detail page. Silence it with `withView: true`.

## [v1.8.0] — 2026-09-16

**Minor — one default changes, and it removes a button.** Pairs with
`@ariyatech/dynamic-ui` **1.7.3**.

> **Upgrading:** `ColumnAction::generateActions()` no longer emits a **show** button.
> A table that calls it and has **not** linked its primary column to the show page now
> has no route to its detail page at all. Either link the primary column (§3.3.2, the
> point of this release) or restore the button per call with `withView: true`.

### Changed

- **`generateActions()`'s `$withView` defaults to `false`.** A row now reaches its
  detail page through its own primary cell — the name/code column, rendered as a link —
  so a show button beside it is a second control to the same place. Deliberate and
  breaking-ish; see the note above.

- **`DynamicTable::exportableColumns()` no longer drops every `has_action` column.**
  It never occurred to the old filter that a `has_action` column could *be* data: a
  linked primary column carries the flag, so the export quietly lost its identifying
  column — a sheet of orders with no order number. A **pure** actions column is the one
  with no `search_key` (`actions()` never sets one, a real data column always has it),
  and that, not the flag, is now what excludes it.

- **`TableExporter` writes an action cell's `label`.** The label is the text the table
  displays, so it is what belongs in the sheet; the old path `json_encode`d the whole
  `ColumnAction` array into the cell. Ordinary arrays — a tags list, a translations map
  — still serialise exactly as before: a cell counts as action-shaped only when every
  entry carries `link` or `emitName`.

### Added

- **`NUXT_INTEGRATION.md` §3.3.2 "Navigating to a show page"** and **§3.3.3** (the show
  page's relational fields), with the three gotchas that each cost real debugging:
  use the fluent `->hasAction()` and not `TableColumn::actions()` (which zeroes
  `searchable`/`sortable` at construction and would cost the table its name search);
  mark the column `->cardTitle()` if the resource also renders as cards; and the export
  follows the label.
- **`EXAMPLES.md` — the worked Member table is now the reference implementation**: a
  linked name column, a relational `branch_id`/`branch` cell that still filters by the
  foreign key, row actions without a show button, and a `ShowField::link()` relational
  field on the show page (the first time `ShowField::link()` is demonstrated at all).
- §6.3 gains a note that a relational show field is a `link` by default.

## [v1.7.2] — 2026-09-16

**Documentation only — no package code changed.** Pairs with
`@ariyatech/dynamic-ui` **1.7.2**, which is where the matching frontend wiring shipped.

### Added

- **`EXAMPLES.md` §8.8 — the app shell.** There was no sidebar example anywhere in this
  repo, which is how a convention as load-bearing as "the nav ships on the session
  request" (§9.6) ends up re-derived per project. The recipe is the full triad:
  - a **`SidebarService`** that builds the nav **gated by the same abilities the API
    uses** — that is the whole point of the rule, since a nav built from different
    conditions than the policies will advertise sections the API then refuses;
  - a `ProfileController` that injects it, delegates and returns `{ user, sidebar }`,
    demonstrating the Service/Repository rule rather than just asserting it;
  - badge counts riding the same payload, so a count costs no extra request.
- **`ColumnAction::linkAction()` is now demonstrated**, not merely listed in the
  cheat-sheet. §3.2's row gains a custom action beside the `show`/`edit`/`delete`
  helpers, so the general case is visible at the point someone needs it.
- **A note on what `->link()` is for** (§3.1). It sat in the modifier list with no
  explanation, one line above the actions column — the single most likely place to
  reach for it by mistake. It links a cell's own **text** to a related entity and is
  the `toggle` cell's POST target; it is not how a row gets its buttons.
- The add-a-resource checklist gains a step for the nav entry.

### Changed

- `NUXT_INTEGRATION.md` re-synced with the Nuxt layer's copy (§9.6 gained the frontend
  wiring paragraph: `dynamicUi.sessionUrl`, `IDynamicSessionResponse`, and the
  instruction to fetch through the injected adapter rather than a bare `$fetch`).

## [v1.7.1] — 2026-09-16

**Documentation only — no package code changed.** Tagged so host apps can pin the
release whose docs describe what `@ariyatech/dynamic-ui` **1.7.1** expects of this side;
`composer require` against `v1.7.0` and `v1.7.1` installs byte-identical PHP.

Pairs with `@ariyatech/dynamic-ui` **1.7.1**, which is where the behaviour these
sections describe actually shipped.

### Changed

- **`NUXT_INTEGRATION.md` is back in sync with the Nuxt layer's copy — byte for byte.**
  The two had quietly diverged: this copy carried the "`darkTailwindClasses` is
  **derived**, not required" paragraph (which the Nuxt copy lacked) while missing the
  note that the colour must be one the layer *safelists* — a colour added to
  `TailwindClasses` but not to `tailwind.config.ts` generates no CSS and silently does
  nothing. Both now appear in both. Two copies of a document titled "the one JSON
  contract" is the failure mode the rule exists to prevent.

  Syncing also brings over the sections written for `@ariyatech/dynamic-ui` **1.7.1**,
  all of which describe things this side must answer:

  - **§3.5 Inline cell editing** — previously undocumented **anywhere**, despite the
    frontend referencing "§3.5" at a section that did not exist. Covers the
    `editable` / `editableUrl` flags, the `{ id, column, value }` POST, and (new) the
    **response contract**: return `{ row: { … } }` — or an API Resource's
    `{ data: { … } }` — and the whole row re-renders, so an edit that also moved a
    total or a status stays truthful; `{ value, display? }` updates the one cell.
  - **§3.6 Image cells** — `display_type: "image"`, which
    `->displayType(DynamicInputTypes::Image)` already emits. Add `->editable()` and the
    cell uploads a replacement to the **same** `editableUrl` as `multipart/form-data`
    with the same three fields; answer with the stored `url` (or a `row`).
  - **§3.3.1 / §8.3** — `createUrl` alone is now enough to render a page's create
    button, `createButtonTitle` is an optional label, and a tree's `createUrl` written
    as an `:id` template becomes a per-node "add child" instead of a header button.

### Added

- **House conventions, written down as rules** (`CLAUDE.md`, and the matching contract
  sections):
  - **Host logic belongs in a Service or a Repository — never a controller or a model.**
    The Model + Controller + Repository triad `EXAMPLES.md` already demonstrates is now
    a stated rule rather than an example someone may or may not follow. It matters more
    here than in an ordinary Laravel app: a schema builder is exactly the kind of long,
    branching method that migrates into a controller, and once it does, the same table
    can no longer be reused by a dynamic-page resolver (§10.5), an export, or a second
    guard.
  - **A table's clickable targets are `hasAction` + `linkAction`, never a URL on the
    column** (§3.3). `has_action` is the only cell shape the frontend renders as
    *controls* — icon, label, per-mode colour, and the `emitName` hook delete
    confirmation rides on — and a row routinely needs four destinations, not one.
    `TableColumn::link()` (`linkAddress`) stays what it is: a cell's own **text**
    linking to a related entity, and the `toggle` cell's POST target.
  - **The sidebar ships on the session request** — profile / `check-login-status`,
    alongside the user — not a separate `/sidebar` route (new §9.6; §9.1 corrected to
    match). The nav *is* the permission set, decided by the same check that decided the
    user is logged in: two endpoints can disagree, and the window where they do is a
    sidebar advertising a section the API will refuse. One round trip before first
    paint, and a `401` takes the nav with it.
  - **A Nuxt host uses the package's `<AppSplash>` and `<DuiSidebar>`** (new §9.7) —
    `AppSplash` was exported but documented nowhere. Relevant to this side because both
    read fields the backend sends (`brandName`, `home`, `logo`, `variant`).

## [v1.7.0] — 2026-09-15

**Stable.** Pairs with `@ariyatech/dynamic-ui` **1.7.0** — dynamic pages are a shared
payload shape (`NUXT_INTEGRATION.md` §10), so both halves must move together. This
promotes the `v1.7.0-beta.1` line unchanged and adds the one item below.

### Added

- **`darkTailwindClasses` on an action** — a second colour, for dark mode
  (`NUXT_INTEGRATION.md` §3.3, §6). An action's colour has always been a single
  `TailwindClasses` case chosen for a LIGHT panel, and several of them are unusable
  on a dark one: `text-gray-900` is near-black on near-black and the deep `primary`
  steps barely separate from the surface, so an Edit button simply vanished when the
  panel was dark.
  - **`TailwindClasses::dark()`** maps a light colour to its dark counterpart —
    `TextDanger` → `TextRed400`, `TextGray900` → `TextGray100`, the deep `primary`
    steps → `TextPrimary300`. `text-primary` maps to **null** on purpose: it is a CSS
    variable the frontend already flips per mode, so pinning a shade would fight the
    theme. New cases back the mapping: `TextGray100`, `TextGray300`, `TextRed400`,
    `TextGreen400`, `TextYellow400`, `TextSky400`, `TextBlue400`, and the `fill-*`
    twins.
  - **`ColumnAction` and `ShowAction` derive it** when the caller doesn't pass one,
    so every existing call site emits a legible dark mode with no change —
    `ColumnAction::deleteAction()` starts sending `text-red-400` for dark on its own.
    Pass a value to override, or `null` to opt out. `ShowAction::color()` re-derives,
    and `ShowAction::darkColor()` sets it directly.
  - The key is **omitted entirely** when there is nothing to send, so a payload that
    doesn't need it is byte-identical to before.
  - Send the class **unprefixed**; the frontend adds Tailwind's `dark:` variant.

## [v1.7.0-beta.1] — 2026-09-13

**Beta.** Pairs with `@ariyatech/dynamic-ui` **1.7.0-beta.1** — dynamic pages are a
new shared payload shape (`NUXT_INTEGRATION.md` §10), so both halves must move
together. Additive only: the resolve route is registered but inert (the shipped
resolver registry is empty), so installing this changes no existing behaviour.

### Added

- **Dynamic pages (`DynamicPage`) — describe a whole PAGE, not just a form or a
  table.** The frontend ships one catch-all route that asks the backend what an
  unmatched URL is; whatever this answers with is what renders. Adding a screen
  becomes a backend-only change — no new page file, no SPA redeploy.
  - `DynamicPage::table()`, `::cards()`, `::form()`, `::tabbedForm()`, `::show()`,
    `::tree()`, `::html()`, plus fluent `title()`, `description()`, `icon()`,
    `background()` and `meta()`.
  - The wrapped schema is **unchanged** — `::table()` emits exactly the `table_data`
    that `indexTableData` emits, `::show()` exactly the `show` a show endpoint emits.
    One payload shape per type, used by both entry points, so a resolved route and a
    hand-routed one render identically.
  - `table`/`cards`/`tree` also carry `dataUrl` (+ optional `dataKey`): a table
    schema has never named its own rows endpoint, because a hand-written page
    supplied it by knowing its resource, and a resolved page cannot.
  - `::tableFrom()`, `::cardsFrom()`, `::treeFrom()` describe a rows page by its
    **two existing endpoints** — `index-data` for the columns, `index` for the rows —
    emitting `schemaUrl` instead of an inline schema, so a resolver can hand over the
    routes it already has without building a table it may not need. Inline `::table()`
    still wins where the schema depends on the request (a per-tenant column set, a
    role-filtered action list) and saves the extra round trip.
  - `->layout('admin'|'customer'|…)` names the frontend layout the page renders
    inside. It has to come from here: the frontend registers ONE route for every
    dynamic page, so a layout fixed there would wrap an admin table and a
    customer-facing detail page in the same shell. Omit it for the route's fallback.
- **The resolve request carries the user's `domain`.** `$request->query('domain')` is
  the host the *browser* is on. The `Host` header this side receives belongs to the
  call the frontend made — the API's own domain — and under SSR that call comes from
  the Nuxt server, so a multi-domain app could not otherwise tell `admin.acme.com`
  from `shop.acme.com`. Combine it with `path` to resolve one path per domain.
- **`PageResolver` contract + `ConfigPageResolver`.** Maps path patterns to handlers
  from `config('dynamic-ui.pages.resolvers')`. Patterns match in declaration order,
  first hit wins; `{placeholder}` matches one path segment. A handler returning
  `null` declines, so a missing record 404s instead of rendering an empty page.
  Bound with `bindIf`, so an app whose routes live in the database binds its own
  resolver and keeps it.
- **`DynamicPageController` + an auto-registered `GET /api/dynamic-page` route.**
  Answers `{"page": …}` or a real **404** — the frontend tells "no such page" from
  "the request failed" by status, and collapsing the two would make a backend outage
  look like every URL in the app having been deleted. Request paths are normalized
  (query string, full URLs, `..` and repeated slashes) before any pattern sees them.
- **`DynamicPageType` enum** — the seven page types, with `needsRows()`.
- **`dynamic-ui.pages` config block**: `enabled`, `route`, `middleware`, `resolvers`.

### Notes

- The route is registered by default but **inert by default**: the shipped resolver
  registry is empty, so it answers 404 to everything until a host adds patterns.
  Installing the package gains one harmless route and changes no existing behaviour.
- Put the endpoint behind your auth middleware — a resolver can describe any page in
  the app, so it should be no more public than the pages it describes.
- `html` pages are **sanitized by the frontend** against an allowlist before
  rendering: scripts, event handlers, `style` attributes and `javascript:` URLs do
  not survive. Don't ship markup that depends on them.

---

## [v1.6.0] — 2026-09-03

Pairs with `@ariyatech/dynamic-ui` **1.6.0** — a `color` field's `allowClear` key is
a shared payload addition (`NUXT_INTEGRATION.md` §2.17).

### Added

- **`DynamicInput::color()` is now clearable by default.** It returns the new
  `ColorInput`, which carries an `allowClear` flag (default **true**) serialized into
  the field payload. The frontend uses it to show a "Clear" control that submits
  `null` instead of forcing a hex fallback — `ColorInput::allowClear(false)` requires
  a value once set. `ColorInput::validationRules()` accepts `null` whenever
  `allowClear` is true, regardless of `required`, so the clear button never submits a
  value the field itself would reject.

## [v1.5.0] — 2026-09-01

Pairs with `@ariyatech/dynamic-ui` **1.5.0** — `sortableColumns`/`sort_url` are
shared payload keys (`NUXT_INTEGRATION.md` §6.2).

> Jumps straight from v1.2.0 to v1.5.0: the v1.2.1–v1.4.0 tags already exist on
> origin but were mis-tagged (all three point at the same commit as v1.2.0, with
> none of that content) — they're left alone rather than force-moved. This
> release is numbered to match the paired `@ariyatech/dynamic-ui` release instead.

### Added

- **`TableSection` columns can be marked sortable.** `->sortableColumns([...])`
  restricts which column keys the frontend shows a sort control for — omit the
  call to make every column sortable (the default), or pass `[]` to disable
  sorting entirely. `->sortUrl($url)` switches a header click from sorting the
  embedded `rows` in the browser (the default) to GETting `$url` with
  `sort_column`/`sort_direction` query params instead, for tables too large to
  sort client-side.

## [v1.2.0] — 2026-08-21

Pairs with `@ariyatech/dynamic-ui` **1.2.0** — `background` is a shared payload key
(`NUXT_INTEGRATION.md` §2.16, §6.7).

### Added

- **`->background()` on `DynamicForm`, `TabbedForm` and `DynamicShow`.** A page-level
  backdrop for the surface behind the content — a tenant's brand colour, a cover image,
  a watermark behind a certificate form:

  ```php
  DynamicForm::make($submitLink, '/invoices')->background('#0f172a')
  TabbedForm::make($patient->name)->background($clinic->brand_color)
  DynamicShow::make($tenant->name)->background($tenant->cover_url)
  ```

  Takes a hex colour (`#0f172a`, `#fff`) or an image URL under the same sources an
  `icon` accepts — absolute `http(s)`, a base64 `data:image/…`, or a root-relative
  path — and the frontend cover-fits an image. **The key is omitted from the payload
  when unset**, so nothing changes for a page that doesn't ask for one, and passing
  `null` removes it again.

  Anything the frontend doesn't recognise is ignored and the default surface is kept:
  it validates the value before it reaches a `style` attribute rather than
  interpolating it, so a protocol-relative `//host/bg.png`, a `javascript:` string, or
  a value carrying a quote or paren cannot inject CSS. Don't rely on that as your only
  guard — a `background` sourced from user input should still be validated here.

  `TabbedForm::make()` gained a matching fourth argument, and `DynamicShow`'s
  constructor a fourth promoted property, so the backdrop can be set at construction
  as well as fluently.

---

## [v1.1.5] — 2026-08-19

Pairs with `@ariyatech/dynamic-ui` **1.1.5**, which renders all four additions below.
Shared contract: `NUXT_INTEGRATION.md` §2.15 (`redirectTo` / `redirect_to`), §6.0
(icon as URL), §7 (`saveAll`).

### Added

- **`redirectTo` accepts a LIST of destinations, not just a URL.** Pass
  `RedirectOption`s to `DynamicForm::make()` (or the new fluent `redirectTo()`) and the
  frontend stops deciding for the user: once the save succeeds it offers those
  destinations as buttons, plus *"stay on this page"*.

  ```php
  DynamicForm::make($submitLink, [
      RedirectOption::make(trans('invoices::form.back'),  route('nuxt.invoices.index'), LucideIcons::List),
      RedirectOption::make(trans('invoices::form.again'), route('nuxt.invoices.create')),
  ])
  ```

  `RedirectOption::make($name, $url, ?LucideIcons $icon = null)` · `icon(LucideIcons)`
  → `{ name, url, icon }` (null icon stripped). A plain string still ships as-is and
  behaves exactly as before, so nothing existing changes.

  The schema is built *before* the save, though, so it can't name a route that depends
  on the result — return a **`redirect_to`** from `store`/`update` for that. It
  overrides the schema's `redirectTo` and takes the same two shapes:
  `['message' => …, 'id' => $invoice->id, 'redirect_to' => "/invoices/{$invoice->id}"]`.

- **`TabbedForm::saveAll(bool)`** — controls the frontend's batch **Save all** button
  above the tabs, which submits every tab in order, ticks the ones that landed, crosses
  the ones that didn't, and on a retry re-sends only what's still missing. **On by
  default** (`saveAll` is always emitted, so the payload is self-describing); pass
  `false` for a page whose tabs must be saved deliberately one at a time — e.g. a tab
  that emails the customer on save.

- **A detail page's `icon` may be an image URL, not only a `LucideIcons` case.** Every
  icon field on the show models — `DynamicShow`, `ShowTab`, `ShowAction`, `ShowField`,
  `KeyValueSection`, `ListSection`, `ListItem`, `TableSection`, `CustomSection` — is now
  typed `LucideIcons|string|null`, so a record with its own artwork shows it instead of a
  generic glyph: `DynamicShow::make($tenant->name, $subtitle, $tenant->logo_url)`. The
  frontend decides by the shape of the value (absolute `http(s)`, `data:image/…`, or a
  leading `/` ⇒ `<img>`; otherwise a Lucide name), and renders nothing for anything else.
  The unwrap lives once in the new **`LucideIcons::nameOf()`** helper, which serializes
  an enum case or a raw string and collapses `''` to null so it's stripped like a
  missing icon. Enum cases keep working unchanged.

### Changed

- **Tab `key`s now decide which tab the frontend opens** — they're carried in the URL
  hash (`…/patients/9/show#records`), so a show page's Edit action hands its open tab to
  the matching `TabbedForm`. Nothing to change in existing code, but keep a `ShowTab`'s
  key equal to the `FormTab` key that edits it and "I was on tab #3, I hit Edit" lands
  on tab #3. An unknown key falls back to the first tab.

- **`DynamicInput::file()` vs `image()` documented as the distinct widgets they are.**
  No payload change — both types already existed — but the frontend used to render
  them with the same image picker, which *rejected* non-images. It no longer does
  (`@ariyatech/dynamic-ui` 1.1.5), so the choice now matters: send `image` only for
  pictures, `file` for anything else.

- **The Telegram backup caption now leads with `app.url`.** One chat usually collects the
  dumps from several deployments, and `app.name` is often identical across them — staging
  and production announce themselves the same way, so you can't tell which host a dump
  came from without opening it. The URL goes on its own first line, above the existing
  name/connection/database/size block, and falls back to `App_URL` when unset.

---

## [v1.1.4] — 2026-08-02

### Added

- **Dev-mode header** — send a `dev-mode` header with any request and the response
  strips away all structural / UI metadata, returning only each field's `name`, `value`,
  and `type`. Works on every serializable model: `DynamicForm`, `TabbedForm`,
  `DynamicShow`, `DynamicTable`, and `DynamicTree`. Designed for Postman — see exactly
  which fields exist and what they hold without wading through the full schema.

- **`TableColumn::color()` factory method** — a colour-swatch column (`type: color`,
  not searchable/sortable). Replaces the verbose `new TableColumn(type: Color, searchable: false, …)` pattern.

- **`DynamicForm::toFormRequest()`** — the flat list of field names the form submits, and
  nothing else. Handy for eyeballing (or pasting into Postman) exactly which keys an
  endpoint expects without wading through the full schema:
  `return response()->json($form->toFormRequest());` →
  `["first_name", "last_name", "email", "lat", "lng", "addresses[0][label]", ...]`.
  Names come from each field's new `formRequestNames()`, so a `MapInput` expands to its
  `lat`/`lng` keys (not the map's own name) and repeatable rows keep their bracket
  notation. Duplicates are collapsed; only field/container objects contribute
  (pre-serialized array inputs are skipped, like `validationRules()`).

- **Per-row background colour in a show-page table.** `TableSection::row($row, $color)`
  takes an optional hex colour that tints that row's background in the rendered table; it
  rides on the reserved `TableSection::ROW_COLOR_KEY` (`_row_color`) the frontend reads
  (`@ariyatech/dynamic-ui` v1.1.4). Omit it (or pass null) to keep the default surface.
  When building rows in bulk with `rows()`, include the `_row_color` key yourself.

- **`dynamic-ui:backup-telegram` — off-site database backups to Telegram, on by default.**
  Dumps a database (MySQL/MariaDB via `mysqldump`, PostgreSQL via `pg_dump`, SQLite by
  copy), **zips** it (a real `.zip`; gzip `.sql.gz` fallback when the zip extension is
  absent) and sends it to a Telegram chat. The service provider **registers the command
  and schedules a daily run** (default `17 3 * * *`); disable the schedule with
  `DYNAMIC_UI_BACKUP_ENABLED=false` (the command still runs by hand). The password rides
  in the process environment, never on the command line, and the dump streams to disk
  rather than buffering in memory.

  The bot token and chat id ship as **private, non-publishable defaults**: they live in
  `config/dynamic-ui-secrets.php`, which is deliberately absent from the provider's
  `publishes()` list, so `vendor:publish` never copies the credentials into a host app's
  committed config. They are merged in at runtime only as a **fallback** — set
  `DYNAMIC_UI_BACKUP_TELEGRAM_TOKEN` / `DYNAMIC_UI_BACKUP_TELEGRAM_CHAT` (or a value in the
  published `config/dynamic-ui.php`) to route backups to your own bot and the private
  defaults are never used.

- **Custom show-page sections (`CustomSection`, §6.2).** The show-page counterpart of
  `CustomComponentInput` (the form's escape-hatch field). A section the server declares
  but the host renders — for domain-specific visualisations (charts, maps, timelines, …)
  the library has no built-in for. `CustomSection::make('order-timeline')` adds a section
  tagged `type: "custom"` with a `component` name and optional `componentProps`; the Nuxt
  layer's `DynamicShowComponent` exposes a `#custom-section` slot the host fills with
  whatever component it likes, switching on `section.component`. It keeps its position
  in the tab's section list and works across tabs. Frontend counterpart:
  `@ariyatech/dynamic-ui` 1.1.4.

- **Schema-driven sidebar (`DynamicSidebar` + `SidebarItem`, §9).** Define the app
  shell's navigation in PHP — brand name, logo, variant, and the full nav tree with
  Lucide icons, count badges, and collapsible groups — and return it as JSON. The
  Nuxt `<DuiSidebar>` renders it with no hard-coded routes. See
  `NUXT_INTEGRATION.md` §9 for the contract.

## [v1.1.3] — 2026-07-21

### Documentation

- **`CustomComponentInput` — where the host's `#custom` slot goes.** No server-side change:
  this release only syncs the shared contract with the frontend counterpart
  (`@ariyatech/dynamic-ui` 1.1.3), which fixes custom fields rendering nothing in
  tabbed forms and in a show page's action form. That counterpart release also carries
  mobile-layout fixes (tree columns no longer clipped; forms and show pages sit closer to
  the screen edge) — all frontend-only, with no backend change.

  A field declared with `DynamicInput::customComponent()` now renders in both. Nothing
  changes for a host passing `#custom` to `DynamicFormComponent` — including a tabbed form,
  where the slot is forwarded into every tab. The exception is a show page's action form
  (§6.4): `DynamicShowComponent` renders that modal itself, so the slot goes on
  `DynamicShowComponent`. See NUXT_INTEGRATION §2.13.

## [v1.1.2] — 2026-07-14

### Added

- **`ListInput`** (`DynamicInputTypes::ListField`, `DynamicInput::list()`) — the
  `features[]` / `names[]` field, submitting a plain array of scalars.
  `->itemType(DynamicInputTypes::Number)` / `->minItems()` / `->maxItems()` /
  `->maxLength()`. Cast the column: `protected $casts = ['features' => 'array']`.

  Distinct from `TagsInput` despite both submitting arrays: tags are deduped chips for
  short keywords, a list is real input rows for content, keeps duplicates, and its order
  is data. Keywords ⇒ tags, content ⇒ list.

  `maxLength` is validated **per element** and `maxItems` server-side — the widget caps
  what a user can type and how many rows the add button offers; `curl` respects neither.
  See NUXT_INTEGRATION §2.14.

- **`CustomComponentInput`** (`DynamicInputTypes::Custom`) — a field the server declares
  but the host renders. `DynamicInput::customComponent($name, $label, $component)` +
  `->component()` / `->componentProps()`. The frontend renders it through a scoped `#custom`
  slot at the field's declared position, and its value submits under `name` like any input.
  Emits `component` + `componentProps`; validates presence only (the value can be anything —
  constrain it in your FormRequest). See NUXT_INTEGRATION §2.13.

  `DynamicInput::` now covers **every** form type in the enum, custom included.

## [v1.1.1] — 2026-07-14

### Fixed

- **A `TableSection` actions column rendered as raw JSON.** `ShowColumn` had no notion of
  actions, so a `ColumnAction[]` cell fell through to the text renderer. Added
  `ShowColumn::actions('actions', …)` (new `ShowFieldType::Actions`): the frontend renders
  the row's `ColumnAction[]` as buttons and routes them through the page's action handler,
  so a `deleteButtonClicked` gets the shared confirm-modal + refresh like a table delete.
  Also `ShowColumn::rating($key, $label, $max)` for star cells in a table section.

### Added

- **`DynamicInput::` is now a complete entry point to every form type.** Factories for
  the types that previously had none — `image()`, `password()`, `url()`, `emoji()` — plus
  delegating factories for the specialised inputs, which live in their own classes but no
  longer have to be *found* before a form can be built: `select()`, `multiSelect()`,
  `map()`, `rating()`, `tags()`, `range()`, `signature()`, `phone()`, `orderableList()`.
  You no longer need to know which class backs which type.

- **`EmojiInput`** (`DynamicInputTypes::Emoji`) — a picker; submits the glyph itself
  (`"🍎"`), not a shortcode or a codepoint, so the value renders anywhere a string does.

  > Store it in a **utf8mb4** column. MySQL's "utf8" is three bytes per character and
  > cannot hold an emoji at all — the insert either throws or silently truncates the row
  > at the emoji, depending on strict mode.

### Fixed

- **Validation rules were silently collapsing to `string` for several types.**
  `typeRule()` returned a *single* rule, so any type needing more than one lost the rest:
  a `color` field accepted `"banana"` and a `url` field accepted anything at all. It is now
  `typeRules()`, returning a list, and covers every type:

  | Type | Rules |
  |---|---|
  | `email` | `email` |
  | `url` | `url` |
  | `password` | `string`, `min:8` |
  | `color` | `string`, `regex:/^#(?:[0-9a-fA-F]{3}\|[0-9a-fA-F]{6})$/` |
  | `emoji` | `string`, `max:16`, emoji codepoint `regex` |
  | `number` | `numeric` |
  | `date`, `datetime-local` | `date` |
  | `time` | `date_format:H:i` |
  | `boolean` | `boolean` |
  | `file`, `image` | `file` |

  `typeRule()` is kept as a deprecated shim so an override in a consuming app keeps
  compiling.

### Changed (small breaking)

- **`RangeInput::range()` is now `RangeInput::bounds()`.** PHP forbids an instance method
  and an inherited *static* method sharing a name, and `DynamicInput::range()` — the
  factory that makes every type reachable from one place — wins the name.
  `RangeInput::make('x','y')->range(0,100)` → `->bounds(0,100)`, or use
  `DynamicInput::range('x','y',0,100)`.
- **`DynamicInputTypes::MultiSelect` was removed** before anything emitted it: a
  multi-select is `select` + `multiple: true`, which is what `SelectInput::multiple()`
  has always sent. `Text` remains as a documented legacy alias of `String`.

---

## [v1.1.0] — 2026-07-14

The stable release of the `v1.1.0-beta.*` line. No code changes since `beta.3`; the beta
entries are kept for history.

### Headline

- **Cards view** — `TableColumn::cardTitle()` / `cardImage()` / … + `DynamicTable::enableCards()`.
  The same table, re-slotted: no second schema, no second endpoint.
- **Tree view** — `Models\Tree\DynamicTree` + `SearchableModel::tree()` / `prepareTreeQuery()`
  / `moveTreeNode()`. Rows stay flat; the frontend nests them.
- **Inline cell editing** — `DynamicTable::editableUrl()` + `TableColumn::editable()`.
- **Schema-driven header buttons** — `createUrl()` / `createButton()`, alongside `exportUrl()`.
- **New inputs** — `OrderableListInput`, `RatingInput`, `TagsInput`, `RangeInput`,
  `SignatureInput`, `PhoneInput`.
- **New cell renderers** — `TableColumn::rating()` and `TableColumn::toggle()`;
  `ShowField::rating()`.

### Reminders for consumers

- **Whitelist the inline-edit `column`.** It is a client-supplied string in a JSON body;
  feeding it into `update([$column => $value])` is a mass-assignment hole onto any column.
- **`enableExport(true)` alone is not enough** — call `->exportUrl(route(...))`, which sets
  both. With no URL the frontend has nothing to fetch and the button stays hidden.
- **`tree()` is concrete and returns `null`** — existing models are unaffected; only
  hierarchical ones override it.
- **`PhoneInput` excludes `IL` unconditionally**, in both layers (see beta.3).

---

## [v1.1.0-beta.3] — 2026-07-14

### Added

- **Inline cell editing.** `DynamicTable::editableUrl($url)` turns it on; a column opts
  in with `TableColumn::editable()`. A committed cell POSTs exactly:

  ```jsonc
  { "id": <row id>, "column": <the column's search_key>, "value": <the new value> }
  ```

  The frontend derives the **editor** from that column's `type` — the same field the
  filter modal already uses to pick its control — so a `select` column edits through a
  dropdown of its own `allowed_values` and a `date` through a date picker. An editable
  column needs no metadata beyond the flag.

- **`DynamicTable::createUrl()` / `createButton()`** — the page header's create button,
  declared by the schema instead of hand-wired on every page (the same move `exportUrl`
  already made). The backend already knows whether the resource can be created and where
  its form lives. With a URL the button navigates; title-only emits `addButtonClicked`,
  so modal-based creates keep working.

- **`PhoneInput`** (`DynamicInputTypes::Phone`) — an international phone field. It
  submits **E.164** (`"+963931234567"`), not what the user typed: the typed string is
  display-formatted and country-relative (`093 123 4567`, `+963 93 123 45 67`), so
  storing it means the same number lands in the column in half a dozen shapes and can
  never be matched on login, deduped, or handed to an SMS gateway. Validated with a
  canonical `regex:/^\+[1-9]\d{6,14}$/`.

- **`PhoneInput` country list**, server-managed: `onlyCountries()`,
  `preferredCountries()`, `ignoredCountries()` — e.g.
  `->onlyCountries(Country::where('enabled', true)->pluck('iso2')->all())`.
- Proprietary `LICENSE` (already declared in `composer.json`).

### Security

- **Validate the inline-edit `column` against a whitelist.** It arrives as a
  client-supplied string in a JSON body, so feeding it straight into
  `update([$column => $value])` is a mass-assignment hole wide enough to set *any*
  column on the row. Check it against the table's editable columns first, and validate
  the value against that column's type. Called out in the `editableUrl()` docblock.

- **`PhoneInput::EXCLUDED_COUNTRIES` (`['IL']`) is applied at serialisation**, so it
  cannot be bypassed: codes are stripped from `onlyCountries` and `preferredCountries`,
  `defaultCountry` falls back if it names one, and they are appended to
  `ignoredCountries`. The frontend enforces the same list independently. Belt and braces
  on purpose — an allow-list built from a `countries` table would otherwise reintroduce
  the entry the moment a row was inserted.

- Every new input's bounds are enforced **server-side as well as in the widget**. The
  widget only shapes what a user can *do*; the request body is JSON a client can post
  anything into.

---

## [v1.1.0-beta.2] — 2026-07-13

### Added

- **`DynamicTable::createUrl()` / `createButton()`** — the page header's create button,
  driven by the schema rather than hand-wired on each page. The backend already knows
  whether a resource can be created and where its create screen lives, so it says so and
  `PageTitle` renders the button. Pass a URL and the button navigates; set only a title
  and it emits `addButtonClicked` for a host that opens a modal instead.

  Emits `createUrl` + `createButtonTitle` in `table_data`.

### Notes

- Same shape as `exportUrl`, and worth repeating: **`enableExport(true)` alone is not
  enough.** With no URL the frontend has nothing to fetch, so the button stays hidden.
  Call `->exportUrl(route(...))`, which sets both.
- Contract: new §3.3.1 (header buttons), plus a note that a tree renders a header row and
  shares one column grid with every node.

---

## [v1.1.0-beta.1] — 2026-07-13

### Added

- **Cards view** — the same table, re-slotted. **Not** a second schema and not a second
  endpoint: cards render from the same `DynamicTable` and the same rows, so filtering,
  sorting, pagination, export and row actions keep working, and the frontend can toggle
  table ⇄ cards with **no backend change**.

  `TableColumn` gains `cardTitle()` / `cardSubtitle()` / `cardImage()` / `cardBadge()` /
  `cardBody()` / `cardFooter()` / `hideFromCard()` (new `CardSlot` enum); `DynamicTable`
  gains `enableCards()`. None of them touch `type` / `searchable` / `sortable`, so a
  column keeps its filter dropdown and its sort button. An **un-slotted column still
  lands in the card body**, so an existing table produces usable cards with no annotation
  at all.

- **Tree view** — `Models\Tree\DynamicTree`, the hierarchical counterpart of
  `DynamicTable`. The rows stay **flat**: the backend returns the same list the index
  endpoint already returns, each carrying a parent key, and the frontend nests them. No
  recursive Resource, no eager-load ladder, no recursive CTE.

  The trade is explicit — the whole tree loads at once, so `prepareTreeQuery()` **never
  paginates**: a paginated tree silently re-roots every child whose parent landed on
  another page, and the hierarchy it draws is a lie.

  `SearchableModel` gains `tree()`, `getTreeFilterRequestRules()`, `prepareTreeQuery()`,
  `getTreeMoveRequestRules()` and `moveTreeNode()`. **`tree()` is concrete and returns
  `null`** — making it abstract would break every existing model on upgrade; only
  hierarchical models override it. `TableFilter` is reused verbatim (it only ever needed
  column definitions, not a `DynamicTable`).

- **New form inputs**: `OrderableListInput` (drag-sortable; submits `[{id, index}]`),
  `RatingInput`, `TagsInput`, `RangeInput`, `SignatureInput`.

- **New cell renderers**: `TableColumn::rating()` (3 of 5 → three gold stars, two gray)
  and `TableColumn::toggle()` (a flippable switch; given a `link()` the cell POSTs
  `{value}` there itself). Both change only `display_type`, never `type`, so a rating
  column still filters/sorts as a number and a toggle keeps its Yes/No filter dropdown.

- **`ShowFieldType::Rating`** + `ShowField::rating()` — the same gold stars, read-only.

### Security / correctness

- **`moveTreeNode()` re-checks the cycle server-side** and throws `422`. The UI already
  refuses to drop a node into its own subtree, but the endpoint is reachable **without**
  the UI — and a node made its own ancestor detaches that whole branch from every root,
  so the subtree simply vanishes from the tree with no error raised anywhere. Sibling
  positions are rewritten as a whole-list pass inside a transaction, so it self-heals
  gaps and duplicate positions and cannot interleave with a concurrent move.

- **Every bound is enforced server-side, not just in the widget.** The widget only shapes
  what a user can *do*; the request body is JSON a client can post anything into:

  | Input | Rule | Why it matters |
  |---|---|---|
  | `RatingInput` | `numeric\|min:0\|max:<max>` (+`integer` unless `allowHalf`) | The stars only offer 1..max, but nothing stops a client posting `999` — which then renders as 999 stars everywhere. |
  | `TagsInput` | `array` + a **per-element** `string\|max:<maxLength>` | Without the element rule a client posts a 10MB string straight into the column. |
  | `RangeInput` | `numeric\|min\|max` | The slider cannot produce an out-of-range value; the request can. |
  | `OrderableListInput` | ids constrained with `Rule::in` to the items offered | Otherwise a client posts any id and a naive `update()` loop writes a position onto a row it was never allowed to touch. |
  | `SignatureInput` | a plain `string` — deliberately **not** an image rule | On edit the field submits the **stored URL** (unchanged); only a re-signed pad sends a `data:` URL. That prefix is how you tell the two apart, and a stricter rule would fail a form the user never touched. |

### Notes

- `OrderableListInput` submits the index **explicitly** rather than implying it from
  array position: array order survives neither a PHP associative array nor a queue
  round-trip reliably, and a sort column is not where you want to discover that.
  `$row['index']` always means what it says.

---

## [v1.0.0]

Initial extraction of the DynamicUI toolkit: `DynamicForm` (+ containers, tabbed forms,
selects, maps), `SearchableModel` / `DynamicTable` (+ filters, sorting, pagination, Excel
export), and `DynamicShow` (tabs + key-value / list / table sections).
