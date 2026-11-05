# DynamicUI — Laravel package (`ariya-tech/dynamic-ui`)

Describe forms, tables and detail pages in PHP and ship them to the frontend as JSON.
This is one of **two repos**: this `php/` backend and the Nuxt layer `nuxt/`
(`@ariyatech/dynamic-ui`). They release in **LOCKSTEP** — the two version numbers always
match, and only the tag PREFIX differs (`v1.8.2` here, `1.8.2` there) — and they share
one JSON contract, [`NUXT_INTEGRATION.md`](./NUXT_INTEGRATION.md).

## How this package works

- Auto-discovered via `extra.laravel.providers` (`DynamicUIServiceProvider`). It merges
  config, publishes `config/dynamic-ui.php`, registers the backup command and schedules
  it.
- **`composer.json` has NO `version` field** — the git tag *is* the version.
- There is usually **no `vendor/` installed locally**, so a quick one-off repro can need
  a stub: `namespace Illuminate\Contracts\Support { interface Arrayable { public function toArray(); } }`
  before requiring package classes. Lint with `php -l`.
- **There IS a test suite now** — `composer install && composer test` (PHPUnit +
  orchestra/testbench, `tests/Serialization`). It covers what `php -l` cannot: what each
  model class actually **emits** from `toArray()`, which is this package's whole public
  surface. Add a case there for any serialisation change.
  - **The falsy-value rule it enforces:** filter a payload on `fn ($v) => $v !== null`,
    never bare `array_filter()`. Bare `array_filter()` drops `0`, `'0'`, `''`, `false`
    and `[]` too — that silently deleted the `value` of every select option valued
    `"0"`. A key that *should* vanish when empty says so at the key
    (`$this->options ?: null`), so the intent is visible instead of implied.
    Bare `array_filter()` is still right when building a **validation-rule list**, where
    dropping an empty rule is the point.
- Form fields are fluent objects (`DynamicInput::text(...)`, `SelectInput`, `MapInput`,
  `DynamicInputContainer`). Enums are `: string`-backed (`DynamicInputTypes`,
  `FormMethods`, `ShowFieldType`).

## Always-follow rules

- **Encryption follows the key, and removing the key must restore everything** (`wiki/Encryption.md`).
  Anything added for it stays inert with no key: no middleware, no payload fields, no settings tab.
  The env holds only the keys; what gets encrypted comes from the platform settings. The middleware
  sits just after `HandleCors`: a preflight must never reach it, and its own 400s need CORS headers.
- **Keep the shared contract in sync.** If a change alters the emitted payload shape,
  update `NUXT_INTEGRATION.md`, note it in `CHANGELOG.md`, and flag the matching `nuxt/`
  change.
- **Never trust request-body values** — validate them; the body is JSON a client can put
  anything into (see `typeRules()` / the hex-colour rule).
- **A resource screen subclasses `Schemas/Resource{Form,Show,Table}` — it is not
  assembled by hand.** Those three absorb the create/edit boilerplate every host app
  otherwise rewrites per resource (the URL ternary, the title switch, the button
  labels), and they emit byte-identical JSON, so this is a factoring, not a second
  dialect. `build()` is `final` on all three on purpose: the failure mode of a base
  class like this is a subclass that reimplements the assembly and quietly stops
  applying one hook — usually the edit `method()`, which then POSTs an update. Add a
  HOOK, never an override point in `build()`. The raw builders stay correct for a
  one-off with no create/edit pair, and `SearchableModel::table()` stays right for a
  table the model genuinely owns. `README.md` Part 5.
- **Put host logic in a Service or a Repository — never in a controller or a model.**
  A controller resolves a Repository and returns; it does not build schemas, query, or
  normalise input. The triad `EXAMPLES.md` documents is the shape to follow and the
  shape to write examples in:
  - **Repository** (`extends BaseRepository`) — owns this resource: the index query,
    `getDynamicForm(?$model)`, `getDynamicShow($id)`, `table()`/`tree()`, and
    `store/update/delete` with their input normalisation.
  - **Service** (`App\Services\*`) — anything crossing resources or reused by more than
    one Repository (translations, notifications, payments, uploads). A Repository calls
    a Service; a Service never calls a controller.
  - **Controller** — constructor-inject the Repository, validate via a FormRequest,
    delegate, return a Resource. If a method grows past that, the logic belongs one
    layer down.

  This matters more here than in an ordinary Laravel app: a schema builder is the kind
  of long, branching method that quietly migrates into a controller, and once it does
  the same table can no longer be reused by a dynamic-page resolver (§10.5), an export,
  or a second guard.
- **A table's clickable targets are `hasAction` + `linkAction` — never a URL on the
  column.** Declare the column with `TableColumn::actions()` (or `->hasAction()`) and
  fill the row's cell with `ColumnAction`s: the `showAction` / `editAction` /
  `deleteAction` helpers, and `ColumnAction::linkAction()` for anything else.
  `has_action` is the only cell shape the frontend renders as *controls* — icon, label,
  per-mode colour, and the `emitName` hook delete confirmation rides on — and a row
  routinely needs four destinations, not one. `TableColumn::link()` (`linkAddress`) is a
  different feature and still correct for what it is: it turns a cell's own TEXT into a
  link to a related entity, and it is what a `toggle` cell POSTs to. See
  `NUXT_INTEGRATION.md` §3.3.
- **Return the sidebar on the session request**, alongside the user — the profile /
  `check-login-status` endpoint — not a separate `/sidebar` route. The nav *is* the
  permission set, decided by the same check that decided the user is logged in; two
  endpoints can disagree, and the window where they do is a sidebar advertising a
  section the API will refuse. It also keeps the shell to one round trip before first
  paint, and makes a `401` take the nav with it. See `NUXT_INTEGRATION.md` §9.6.
  - Send `brandName` / `home` / `logo` / `variant` with it: the frontend's
    `<DuiSidebar>` and `<AppSplash>` are package components the host must not
    reimplement (§9.7), and they read those fields directly.
- **Publishable vs private config.** `config/dynamic-ui.php` is published into host apps;
  never bake a secret there. Baked-in secrets (e.g. the Telegram backup bot) live in
  `config/dynamic-ui-secrets.php`, which is **deliberately absent from `publishes()`** so
  `vendor:publish` never copies it out, and is merged at runtime only as a fallback.
- **A `component` name is a CONTRACT with the frontend.** `CustomComponentInput` (§2.13)
  and `CustomSection` (§6.2) send a NAME the host resolves — from its registry since the
  layer's 1.13.1, or from a `#custom` slot before that. Send one the host has not
  registered and the field renders **nothing**: no error, no warning, and an empty slot
  is indistinguishable from a field the schema chose to omit. So renaming a component
  here is a breaking change to a host, and it will not announce itself. `EXAMPLES.md`
  §14.
- **The package owns state now, and its tables are prefixed.** `dynamic_ui_backup_*`
  (v1.12.0) are the first tables this package has ever shipped. Anything added later
  carries the same prefix — an unprefixed `backup_settings` in someone else's database
  is a collision waiting to happen — and is LOADED with `loadMigrationsFrom()` rather
  than published, so a host cannot drift a copy away from the column set the code
  expects.
- **Match the surrounding style:** dense, explanatory "why" comments on non-obvious code.

## Releasing

There is no version in `composer.json` — add a dated `CHANGELOG.md` section (Keep a
Changelog + SemVer), commit, then tag **`v`-PREFIXED** (`v1.1.4`). Use the **`release`**
skill (`.claude/skills/release/SKILL.md`) for the full checklist. Commit/tag only when
asked.

- **Release in LOCKSTEP with the other repo.** The two version NUMBERS must always
  match; only the tag PREFIX differs (nuxt `1.8.2`, php `v1.8.2`). A change to one half
  means a release of both, even when the other half has no code change — tag it and say
  so in its changelog ("no code changed; version alignment"). Matching numbers are what
  make it unambiguous which pair belongs together, and the alternative is a support
  conversation that starts by working out which two tags a deployment actually has.


Commit trailer: `Co-Authored-By: Claude <model> <noreply@anthropic.com>` — name the model actually doing the work (today: `Claude Opus 5`), not a fixed version.
