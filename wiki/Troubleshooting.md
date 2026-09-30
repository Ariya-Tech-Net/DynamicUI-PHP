# Troubleshooting

Every entry here is a bug that actually shipped. They're written down because none of them
were obvious from the symptom.

---

## `npm i` fails with ERESOLVE on firebase

```
Could not resolve dependency:
peerOptional firebase@"^10.0.0 || ^11.0.0" from @ariyatech/dynamic-ui
```

**Upgrade to ≥ 1.1.0-beta.3.** The layer pinned `firebase@^10 || ^11` while apps are on 12.

The same trap sat one line below in `lucide-vue-next: "^0.400.0"`: on a **0.x** version a
caret pins the **minor**, so `^0.400.0` means `>=0.400.0 <0.401.0` and every lucide release
after 0.400 was an ERESOLVE waiting to happen. Both are widened now.

---

## `[dynamic-ui] services not provided`

Thrown by every component that calls `useDynamicUi()` — **in the browser only**, while
`nuxt build` stays green.

**Upgrade to ≥ 1.0.1.** The inject key was a plain `Symbol()`, whose identity is
per-module-evaluation — and `core/context.ts` is evaluated **twice** in a Vite dev server:
the bare specifier gets pre-bundled by the dep optimizer into a chunk carrying its own copy,
while the package's `.vue` files import `../../context` as source. The plugin provided under
one symbol, `useDynamicUi()` injected the other.

`Symbol.for()` interns it in the global registry, so every copy agrees. SSR loads the module
once, which is why only the browser broke.

If you're stuck on an old version, the workaround is
`vite: { optimizeDeps: { exclude: ["@ariyatech/dynamic-ui"] } }` — delete it once upgraded.

---

## `WARN [dynamic-ui] N of 6 env keys are not set`

Printed once when the dev server or a build starts, listing every env key the layer
reads that nothing set, and what the app does without each one.

**It is not an error.** Every one of those keys has a fallback — that is exactly why the
warning exists: an unset key is otherwise invisible until the feature it feeds silently
does nothing hours later ("the map is grey", "every request 404s against the Nuxt
origin"). The list is the full set, so a key you deliberately leave off (`mapQuery` in an
app with no maps) is reported too.

A value supplied **any** way counts as set and drops out of the list: either env name
(build-time or the derived runtime one — README §2.4 has the table), or
`runtimeConfig.public.dynamicUi` in your own `nuxt.config.ts`. That check runs on
`modules:done`, so a host module that writes runtime config also counts.

To silence the block entirely:

```ts
// nuxt.config.ts
dynamicUi: { envWarnings: false },
```

---

## `nuxt build` fails: `Missing "./components/form/BaseInput.vue" specifier`

```
[nuxt:ssr-styles:client] Missing "./components/form/BaseInput.vue" specifier in "@ariyatech/dynamic-ui" package
```

**Upgrade to ≥ 1.1.1.** Only a *production* build hits this — dev never did.

The layer aliases `@ariyatech/dynamic-ui` → `<layer>/core`, so a component at
`core/components/form/BaseInput.vue` is imported as
`@ariyatech/dynamic-ui/components/form/BaseInput.vue` — the `core/` segment stripped. That
alias works inside Vite, but Nuxt's SSR-styles plugin resolves the same specifier through
Node's package `exports`, which only exposed `./core/*`. No `./components/*` → "Missing
specifier".

Fixed by a `"./*": "./core/*"` catch-all in the exports map. If you're patching an older
version yourself, that one line is the whole fix.

## The select's options / chips are Vue-green, not my brand

**Delete `import "vue-multiselect/dist/vue-multiselect.css"` from your host.** The layer
already imports *and themes* it. Your import lands **after** the layer's stylesheet and
repaints everything green.

Why it wasn't just a specificity fix: the override was `.multiselect__tag`, the *same*
specificity as the vendor rule, so it only ever won on source order — and source order was
never ours to control. The overrides are now scoped under `.multiselect` (0,2,0), which
wins regardless. But the stray import is still dead weight.

Related: `.dark .multiselect__option` is `(0,2,0)` and **out-specified** the highlight rule
`(0,1,0)`, so the accent went gray in dark mode. Both are fixed; if you're theming vendor
CSS yourself, this is the shape of the bug to look for.

---

## The country dropdown opens *behind* the next field

**Upgrade to ≥ 1.1.1.** The cause is worth internalising because it recurs:

**`backdrop-filter` creates a stacking context.** The tel wrapper had `backdrop-blur` on it,
so the dropdown's `z-index: 50` was **trapped inside the control**. The whole input then
painted at its natural document order, and the field below it covered the open list.

An opaque background gives the same look with no stacking context. Anything that creates one
— `backdrop-filter`, `transform`, `filter`, `opacity < 1`, `will-change` — will do this to a
child popover.

---

## The export button never appears

`PageTitle` renders it `v-if="exportUrl"`. Two causes:

1. **Backend:** `enableExport(true)` alone is **not enough** — with no URL the frontend has
   nothing to fetch. Call `->exportUrl(route(...))`, which sets both.
2. **Frontend (< 1.1.0):** `TableColumns` never copied `exportUrl` out of `table_data`, so it
   was always `undefined`. Fixed — it now falls back to the schema automatically.

---

## Rows-per-page does nothing

**Upgrade to ≥ 1.1.0-beta.1.** `BasePaginator` emitted `update:ItemsPerPage` (capital I), but
`@update:items-per-page` compiles to the prop `onUpdate:itemsPerPage` — so the emit matched
nothing and was silently dropped.

---

## The notifications bell disappears when the sidebar collapses

**Upgrade to ≥ 1.0.1.** `#footer-controls` was `v-if`'d out entirely in the collapsed rail.
It now stays mounted and centred.

And pass `side="top"` — a popover in the footer that opens downward falls off the viewport.

---

## `[object Object]` next to every cell

**Upgrade to ≥ 1.1.0-beta.3.** The value renderer sat *outside* the
`has_action / toggle / rating` `v-if` chain, so it rendered **in addition** to whichever
branch matched — and an actions cell stringified its own `ColumnAction[]`.

`DynamicCell` now also refuses to coerce a non-primitive to text at all: if a cell's value
turns out to be an object, it renders **empty** rather than `[object Object]`. An empty cell
is a signal; `[object Object]` is noise that looks like a crash.

---

## An inline-edit select blanks the cell / doesn't pre-select

**Upgrade to ≥ 1.1.0.** Two separate bugs that masked each other:

1. **value vs text.** `search_key` holds the stored **value** (`0`); `display_key` holds the
   **text** (`"ALL"`). Writing the chosen value into `display_key` made the row render `0` —
   or nothing, when no option text matched.
2. **Type identity.** `<select>` matches options by identity, so a row carrying `"0"` (string)
   against an option whose value is `0` (number) selects **nothing**. Reading
   `$event.target.value` off the DOM always returns a *string*, which destroyed the type on
   commit too.

---

## A dynamic page throws `[nuxt] instance unavailable` on a 401/403

**Upgrade to ≥ 1.9.2.** Two faults stacked on the same path.

The catch-all route re-raised a failed resolve from a **watcher**, and a watcher callback
runs in a reactive flush — no component instance current, no Nuxt context on the stack.
`showError()` and `setPageLayout()` both reach for `useNuxtApp()`, which had nothing to
resolve against. Every Nuxt call the route makes after its top-level `await` now goes
through `nuxtApp.runWithContext()`, including the resolve itself — so a host HTTP adapter
that refreshes a token or reads a cookie on a 401 finds a context too.

It surfaced on 401/403 rather than on a 404 because those are the statuses that reach that
branch with the session already gone, which is also the second fault: a failed resolve was
raised as **502** whatever the backend said. It now keeps its own status — any `400`–`599`
passes through, and only a request that produced no usable status at all becomes a 502.

**Since 1.16.0**, that status also no longer reaches your `error.vue` at all — a
failed resolve renders `<DynamicErrorPage>` **in place** instead of a fatal takeover (see
Dynamic-Pages.md), and it can tell an expired session ("sign in") from a dead backend
("try again") on sight.

---

## A table image won't open a file picker

**`->image()` is not the image cell.** `TableColumn::text('name')->image('photo_url')` hangs
a small avatar *beside* a text cell and leaves the cell text, so `->editable()` on it gives
you a text box over the name and a thumbnail that ignores clicks — the editor dispatches on
`display_type`, which never became `"image"`.

```php
TableColumn::imageCell('avatar', trans('users::table.photo'))->editable()   // ✅ 1.9.2+
TableColumn::text('avatar')->displayType(DynamicInputTypes::Image)->editable()
```

Also check the **table** carries `->editableUrl(...)`: a column's `editable` does nothing
without somewhere to commit to.

---

## A toggle flips but the row keeps its old `_row_color`

**Answer with the row.** The toggle POSTs to its own `linkAddress` and used to read only
`message` off the response, so anything the server recomputed — the tint, a timestamp, a
status — stayed as it was until the table refetched.

```jsonc
{ "message": "User blocked", "row": { "id": 7, "active": false, "_row_color": "#FEE2E2" } }
```

From **1.9.2** that row is merged over the one on screen, exactly as an inline edit's
response already was. A response carrying only a message still works — the switch moves,
nothing else does.

---

## The emoji I saved came back mangled / the insert failed

**Your column is `utf8`, not `utf8mb4`.** MySQL's "utf8" is three bytes per character and
**cannot hold an emoji**. Depending on strict mode the insert either throws or silently
truncates the row *at* the emoji.

```sql
ALTER TABLE categories MODIFY icon VARCHAR(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

---

## Spacing collapses in Arabic (RTL)

You used **`space-x-*`**. It sets `margin-left` on children — a *physical* direction that
does not flip. Use `gap-*`. Same for `pl/pr` → `ps/pe`, `ml/mr` → `ms/me`,
`left/right` → `start/end`.

---

## ⚠️ Security: the inline-edit endpoint

`column` arrives as a **client-supplied string** in a JSON body. This:

```php
$model->update([$request->column => $request->value]);   // ❌
```

…is a mass-assignment hole wide enough to set `is_admin`, `password` or `balance` on the row.
Whitelist it against the table's editable columns first:

```php
$editable = collect(Product::table()->columnObjects())
    ->filter(fn ($c) => $c->editable)
    ->pluck('search_key');

abort_unless($editable->contains($request->column), 422);
```

## ⚠️ Security: every widget bound is a lie

A widget bounds what a user can **do**. It bounds nothing about what a client can **post** —
the request body is JSON, and `curl` doesn't render your stars.

- the rating stars offer 1–5; nothing stops a client posting `999`, which then renders as
  999 stars everywhere it's shown;
- the slider can't leave `[min, max]`; the request can;
- the tags input caps what can be *typed*; the array in the body can hold a 10MB string;
- the orderable list offers ids you gave it; a client can post *any* id, and a naive
  `update()` loop will happily write a position onto a row it was never allowed to touch.

Every built-in input emits server-side rules for exactly this reason. If you write a custom
one, do the same.
