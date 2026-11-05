---
name: using-dynamic-ui
description: How to USE the ariya-tech/dynamic-ui Laravel package — describe forms, tables, show pages and trees in PHP and return them as JSON for the Nuxt layer to render. Use when building a DynamicForm/DynamicTable/DynamicShow, wiring a controller endpoint, or asking "how do I add a field/column/section".
---

# Using `ariya-tech/dynamic-ui` (Laravel package)

You describe UI in PHP; the package serializes it to JSON; the Nuxt layer
(`@ariyatech/dynamic-ui`) renders it. Every builder is a fluent object that implements
`toArray()` / `JsonSerializable`, so a controller just returns the builder. Namespace is
**`AriyaTech\DynamicUI\…`**. The JSON shape is the contract in
[`NUXT_INTEGRATION.md`](../../NUXT_INTEGRATION.md) — keep both sides in sync.

Authoritative docs (read for depth — don't duplicate them):
- **`README.md`** — full API: every input type, table column, show section, config.
- **`EXAMPLES.md`** — copy-paste recipes for each surface.
- **`NUXT_INTEGRATION.md`** — the exact JSON contract shared with the frontend.

## Forms — `DynamicForm`

`DynamicForm::make($submitLink, $redirectTo)` then `->add(DynamicInput::…)`.
`DynamicInput::` is the single factory entry point for every field:

```php
use AriyaTech\DynamicUI\Models\Form\DynamicForm;
use AriyaTech\DynamicUI\Models\Form\Inputs\DynamicInput;

return DynamicForm::make(route('users.store'), route('users.index'))
    ->add(DynamicInput::text('name', 'Name')->required())
    ->add(DynamicInput::select('role', 'Role', $roleOptions))
    ->add(DynamicInput::text('email', 'Email')->rules(['email']));
```

- The same object serves the frontend schema **and** server validation: `->validationRules()`
  builds the Laravel rules array; `->toFormRequest()` returns the flat list of field names
  (deduped) for a FormRequest. Never trust the raw request body — validate through these.
- Grouping/repeatables: `DynamicInputContainer`; tabs: `TabbedForm` / `FormTab`.

## Tables — `SearchableModel` → `DynamicTable`

A listable model extends `SearchableModel` and implements
`public static function table(string $guard = 'admin'): DynamicTable`. Build columns with
`TableColumn::text(...)` / `TableColumn::select(...)`; the model provides the rows and
`search_url`. Return `Model::table()` from the index endpoint.

```php
public static function table(string $guard = 'admin'): DynamicTable
{
    return DynamicTable::make([
        TableColumn::text('name', 'Name'),
        TableColumn::text('email', 'Email'),
        TableColumn::select('status', AllowedValuesSelectInput::table(route('statuses'))),
    ]);
}
```

## Show pages — `DynamicShow`

`DynamicShow::make($title, $subtitle?, $icon?)` composed of tabs + sections
(KeyValue / List / Table / Custom). A `TableSection` row may carry a per-row background:
`$section->row($row, '#f0fdf4')` stores a validated hex under `_row_color` — the Nuxt layer
tints the row from it (and re-validates). Never interpolate a raw request value into it.
`CustomSection::make('my-widget')->componentProps([...])` adds a section the host renders
via the `#custom-section` slot — for charts, timelines, or anything the library has no
built-in for.

## Config & the backup command

- `config/dynamic-ui.php` is the **publishable** config (`php artisan vendor:publish --tag=dynamic-ui-config`).
  **Never bake a secret here.**
- Baked-in secrets (the Telegram backup bot token/chat id) live in
  `config/dynamic-ui-secrets.php`, which is **deliberately absent from `publishes()`** so
  `vendor:publish` can't copy it into a host app; it's merged at runtime only as a fallback.
- `dynamic-ui:backup-telegram` dumps the DB, zips it (gzip fallback), and sends it to the
  configured chat. The provider schedules it daily when `backup.enabled` is true.

## Rules when working here

- **No `version` in `composer.json`** — the git tag is the version (`v`-prefixed). See the
  `release` skill.
- No `vendor/` locally: lint with `php -l`; a full-autoload repro needs an
  `Illuminate\Contracts\Support\Arrayable` stub. See `CLAUDE.md` for the full rule set.
- Optional encryption needs no controller changes. A host with its own platform endpoint adds
  `DynamicPlatform::encryption()` to its payload. See `wiki/Encryption.md`.
