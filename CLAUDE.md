# DynamicUI — Laravel package (`ariya-tech/dynamic-ui`)

Describe forms, tables and detail pages in PHP and ship them to the frontend as JSON.
This is one of **two independent repos**: this `php/` backend and the Nuxt layer `nuxt/`
(`@ariyatech/dynamic-ui`). They version separately and share one JSON contract,
[`NUXT_INTEGRATION.md`](./NUXT_INTEGRATION.md).

## How this package works

- Auto-discovered via `extra.laravel.providers` (`DynamicUIServiceProvider`). It merges
  config, publishes `config/dynamic-ui.php`, registers the backup command and schedules
  it.
- **`composer.json` has NO `version` field** — the git tag *is* the version.
- There is usually **no `vendor/` installed locally**, so a full-autoload repro needs a
  stub: `namespace Illuminate\Contracts\Support { interface Arrayable { public function toArray(); } }`
  before requiring package classes. Lint with `php -l`.
- Form fields are fluent objects (`DynamicInput::text(...)`, `SelectInput`, `MapInput`,
  `DynamicInputContainer`). Enums are `: string`-backed (`DynamicInputTypes`,
  `FormMethods`, `ShowFieldType`).

## Always-follow rules

- **Keep the shared contract in sync.** If a change alters the emitted payload shape,
  update `NUXT_INTEGRATION.md`, note it in `CHANGELOG.md`, and flag the matching `nuxt/`
  change.
- **Never trust request-body values** — validate them; the body is JSON a client can put
  anything into (see `typeRules()` / the hex-colour rule).
- **Publishable vs private config.** `config/dynamic-ui.php` is published into host apps;
  never bake a secret there. Baked-in secrets (e.g. the Telegram backup bot) live in
  `config/dynamic-ui-secrets.php`, which is **deliberately absent from `publishes()`** so
  `vendor:publish` never copies it out, and is merged at runtime only as a fallback.
- **Match the surrounding style:** dense, explanatory "why" comments on non-obvious code.

## Releasing

There is no version in `composer.json` — add a dated `CHANGELOG.md` section (Keep a
Changelog + SemVer), commit, then tag **`v`-PREFIXED** (`v1.1.4`). Use the **`release`**
skill (`.claude/skills/release/SKILL.md`) for the full checklist. Commit/tag only when
asked.

Commit trailer: `Co-Authored-By: Claude Opus 4.8 <noreply@anthropic.com>`
