# Theming

## Brand colours — set the `--dui-*` hooks, nothing else

```css
/* app/assets/css/main.css */
:root {
  /* RGB channels, so opacity modifiers (bg-primary/10) keep working */
  --dui-primary: 240 72 136;         /* #F04888 */
  --dui-primary-light: 243 109 160;  /* #F36DA0 */
  --dui-primary-dark: 217 18 93;     /* #D9125D */

  /* hex — inline SVG fills + NuxtLoadingIndicator */
  --dui-svg-primary: #f04888;
  --dui-color-primary: #f04888;
  --dui-color-primary-light: #f36da0;
}
```

That's it. Dark mode is covered: each dark rule chains `--dui-dark-*` → `--dui-*` →
the default tier → built-in, so those six variables apply in both modes. Add
`--dui-dark-primary` (and friends) **only** where dark must diverge from your own light
brand.

> **A palette from the server wins over this (1.20.0).** When `/api/platform` sends
> `theme` colours — a preset or colours an admin picked on the ui-settings screen — the
> layer writes them at `:root:root`, which out-ranks your `:root` block regardless of
> stylesheet order. Your CSS is the brand whenever the server sends no colours. Before
> 1.20.0 the two tied and the host's sheet, loading later, always won, so the settings
> screen's colour choice saved but never showed.
>
> **If your Tailwind `primary` reads your OWN variable** (`primary: "rgb(var(--brand) /
> <alpha-value>)"`), out-ranking `--dui-*` is not enough — those classes never read it.
> Default your variable through `--dui-platform-*`, the same palette under names that
> exist only when the server sent one:
>
> ```css
> :root { --brand: var(--dui-platform-primary, 240 72 136); }
> .dark { --brand: var(--dui-platform-dark-primary, var(--dui-platform-primary, 240 72 136)); }
> ```
>
> Not through `--dui-primary`: if you also set `--dui-primary: var(--brand)`, that is a
> cycle and both go invalid.

### The three tiers (1.10.0)

```
dark:   --dui-dark-*  →  --dui-*  →  --dui-default-dark-*  →  --dui-default-*  →  built-in
light:  --dui-*       →  --dui-default-*  →  built-in
```

`--dui-default-*` is where the package writes its own **default panel theme** — the
`panel` preset, painted when the platform endpoint sends no colours, so an unbranded
tenant still gets a coherent app instead of the legacy gold.

You will never need to set it, and that is the point: it sits *below* `--dui-*`, so
setting your brand in the block above still wins. If the package had written its default
into `--dui-*` instead, its injected `<style>` would have tied with your stylesheet on
specificity and beaten it on document order — and every already-branded app would have
turned indigo on upgrade.

Turn it off with `NUXT_PUBLIC_DYNAMIC_UI_DEFAULT_THEME=""`, or pick another preset by
slug — see the ten below.

## Ten named presets (1.11.0)

Each sets all **four** theme colours in **both** modes, so picking one finishes the job
rather than leaving three more hexes to choose that go with it.

| Slug | Label | | Slug | Label |
|---|---|---|---|---|
| `panel` | Indigo Panel | | `amber` | Sunset |
| `light-blue` | Light Blue | | `crimson` | Crimson |
| `blue` | Deep Ocean | | `rose` | Rose |
| `emerald` | Forest Green | | `violet` | Plum |
| `teal` | Mint | | `slate` | Graphite |

The **slug is stored and the label is shown**, so a display name can change without
migrating a settings column. That is also why the eight 1.10.0 slugs kept their names
and only gained labels: renaming one silently un-brands every tenant who picked it.

```php
DynamicTheme::presetOptions();          // ['light-blue' => 'Light Blue', …] — for a picker
DynamicTheme::preset('light-blue');     // the theme itself
```

```ts
themePresetOptions()   // [{ value, label, swatch: [4 hexes] }] — a picker that shows the palette
```

## The fourth colour: `secondary`

The accent beside the brand — a secondary action, a chart's second series. It gets the
same three-tier treatment as the primary:

```css
--c-secondary      /* channels, so bg-secondary/10 works */
--color-secondary  /* hex, for inline SVG */
```

and is registered with Tailwind, so `bg-secondary`, `text-secondary` and
`border-secondary` are available.

Its built-in fallback is the **primary's own channels**, not a second hardcoded hue: an
app that has never set an accent should look monochrome-branded rather than sprouting an
arbitrary teal next to its logo. There is deliberately no numeric ramp — a secondary is
used as one tone, and nine shades of it would be nine more literals to keep in step with
a palette the server owns.

## Brand from the server (`/api/platform`)

The same hooks can come from the backend instead of a stylesheet — name, icon, favicon and
colours, from one public endpoint (`NUXT_INTEGRATION.md` §11). The layer's
`dynamic-platform` plugin fetches it and injects a `<style id="dui-theme">` through
`useHead`, which is why the brand is in the document *before* first paint rather than
repainting a tick after it.

It is requested **once per app start, and from the browser as well as the server.** SSR
fetches it so the first paint is branded and the value rides the page payload; the client
then re-validates in the background at every app start, without blocking boot, and
repaints if anything moved. That second request is what stops a cached HTML response — a
CDN, an `swr`/`isr` route rule, a prerendered route, the back-forward cache — from pinning
a tenant to the brand that was current when the page was *rendered*.

A failed refresh keeps whatever is already on screen: nothing here blanks a working brand.
If you would rather it never made the second request, drop your own
`app/plugins/dynamic-platform.ts` in the host — a host plugin of the same name wins over
the layer's.

The payload also drives the **favicon** (plus `apple-touch-icon`), a `<meta
name="theme-color">` derived from the brand, and — through `iconDark` / `faviconDark` —
separate light and dark assets, swapped with the *app's* colour scheme rather than the
OS's. `<DuiSidebar>` picks up `platform.icon` and `platform.name` on its own when its
`logo` / `brand-name` props are empty; anywhere else, read them from `usePlatform()`:

```ts
const { name, icon, favicon, theme, themeColor } = usePlatform()
```

It reads the plugin's state and never re-requests.

## Do NOT override `--c-primary*` directly

It looks like it should work. It doesn't, and it fails *intermittently*, which is worse.

The layer declares `--c-primary*` inside `@layer base`, which **Tailwind v3 flattens to
plain CSS** — it is not a native cascade layer. So your `:root {}` ties on specificity and
wins only if your stylesheet is injected **later** — and you don't control that, because
the layer owns `tailwindcss.cssPath`.

Worse: the layer's `.dark {}` block **out-specifies** a bare `:root {}`. So a brand that
wins in light mode silently **reverts to gold in dark mode**.

The `--dui-*` hooks sidestep all of it: the layer only ever *reads* them and never
declares them, so any value you set wins at any specificity, in any order.

## UI themes — the component look (1.20.0)

Colours are one axis; the **shape** of inputs, buttons and tables is another. Seven UI
themes ship, all in the one stylesheet, and the **server** picks one per tenant with
`uiTheme` on the platform payload (`NUXT_INTEGRATION.md` §11.11) — written from the
ui-settings screen's *Interface style* field. There is no env var for it.

| `uiTheme` | Look |
|---|---|
| `vibrant` *(default)* | glassy, gradient accents — the pre-1.20.0 look |
| `soft` | clean SaaS, large radii, soft shadows |
| `minimal` | flat, dense, hairlines |
| `material` | Material 3 filled fields with floating labels, pill buttons |
| `laravel` | Breeze / Jetstream inputs, uppercase buttons, segmented paginator |
| `shadcn` | shadcn/ui — zinc neutrals, hairlines, soft focus ring |
| `fluent` | Microsoft Fluent 2 — bottom-stroke inputs, DataGrid, high-contrast focus |

The layer sets `data-dui-ui="<name>"` on `<html>` during SSR; each
`assets/css/themes/_theme-<name>.css` is scoped under `:where([data-dui-ui="<name>"])`.
`:where()` adds zero specificity, so a utility on an element still beats the theme.

### The class contract

Every theme defines all of these — a new theme that skips one leaves that component
unstyled in it:

- surfaces — `.card` · `.dashboard-card` · `.dashboard-container`
- labels — `.ui-label` · `.ui-helper` · `.ui-error-text`
- fields — `.ui-input` (+ `--error`, `--disabled`) · `.ui-field-box`, and the vendor boxes
  `.multiselect__tags` / `.dui-tel.vue-tel-input` in the **same selector group** as
  `.ui-input`, so a select can never drift from the text box beside it
- buttons — `.ui-btn` (+ `--primary|secondary|danger|success`, `--sm|md|lg`)
- badges — `.ui-badge` (+ variants)
- tables — `.ui-table-shell` · `.ui-table-head` · `.table-header` · `.ui-table-body` ·
  `.table-cell` · `.ui-table-row`
- pagination — `.ui-pager` · `.ui-pager-info` · `.ui-pager-select` · `.ui-pager-btn`
  (+ `--active`) · `.ui-pager-gap`
- forms — `.ui-form-shell` · `.ui-form-title` · `.ui-form-actions`
- headings — `.ui-page-title`

A class a component builds at runtime must be spelled out somewhere in source: theme
rules live in `@layer components`, which Tailwind only emits for names its content
scan finds. That is why `BaseButton` maps `size` through a literal table instead of
writing `` `ui-btn--${size}` ``.

## Dark mode

`darkMode: "class"`. The **host** owns the `<html class="dark">` binding:

```ts
const { isDark } = useDark();
useHead({ htmlAttrs: { class: computed(() => (isDark.value ? "dark" : "")) } });
```

Every surface pairs light + `dark:`. If you add one, pair it — a surface with no `dark:`
variant is invisible text on a dark panel, and it will reach production because nobody
tests both.

## RTL

The layer registers `@jd1378/tailwindcss-rtl` (**don't re-register it** — merged plugin
arrays are concatenated, not overridden).

Use **logical** properties, always:

| Use | Not |
|---|---|
| `ps-*` / `pe-*` | `pl-*` / `pr-*` |
| `ms-*` / `me-*` | `ml-*` / `mr-*` |
| `start-*` / `end-*` | `left-*` / `right-*` |
| `gap-*` | **`space-x-*`** |
| `text-start` / `text-end` | `text-left` / `text-right` |

> **`space-x-*` is a trap.** It sets `margin-left` on children — a *physical* direction
> that does not flip. Under RTL the spacing collapses and elements sit flush against each
> other. It's how the button spinner ended up glued to its label in Arabic. Use `gap-*`.

## Tailwind config

`@nuxtjs/tailwindcss` discovers a `tailwind.config.*` in **every** layer and deep-merges
them, host last. You inherit the `primary` scale, the runtime safelist, `darkMode: "class"`
and the RTL plugin automatically.

Two gotchas:

- Merged `plugins` and `safelist` arrays are **concatenated, not overridden** — re-declaring
  `tailwindcss-rtl` registers it twice.
- Your `content` globs don't need to cover the layer; it declares its own (absolute) globs.
