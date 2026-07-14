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
built-in, so those six variables apply in both modes. Add `--dui-dark-primary` (and
friends) **only** where dark must diverge from your own light brand.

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

## Component classes

Defined in `assets/css/themes/_theme-{vibrant,soft,minimal}.css` — each redefines the
same contract:

`.card` · `.ui-input` (+ `--error`, `--disabled`) · `.ui-btn` (+ `--primary|secondary|danger|success`) ·
`.ui-badge` (+ variants) · `.ui-table-shell` · `.table-header` · `.table-cell` ·
`.ui-table-row` · `.ui-form-shell` · `.ui-page-title`

Swap the look by changing which one `assets/css/main.css` imports.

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
