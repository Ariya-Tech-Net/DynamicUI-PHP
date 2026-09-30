# Dynamic pages

Every other page in this wiki renders one *part* of a screen — a form, a table, a
detail view. This one answers the question before that: **what is this URL?**

Normally the frontend owns that answer. You write `pages/products/index.vue` because
you know it needs `table_data`, and `pages/products/[id].vue` because you know it
needs a `show`. But the schema already describes the entire screen. The only thing
those files contribute is *which endpoint to call* — and the backend already knows
that.

So a dynamic page inverts it:

> The frontend registers **one catch-all route**. Any URL no page file claims is sent
> to the backend. Whatever comes back is what renders — or nothing comes back, and
> your normal 404 shows.

Adding a screen becomes a **backend-only change**. No new `.vue` file, no frontend
redeploy.

---

## The flow

```
  browser            Nuxt catch-all              Laravel
     │                     │                        │
     │  GET /products/42   │                        │
     ├────────────────────►│                        │
     │                     │  ?path=/products/42    │
     │                     │  &domain=admin.acme.com│
     │                     ├───────────────────────►│  PageResolver
     │                     │                        │    matches 'products/{id}'
     │                     │  { page: { type: 'show',
     │                     │◄───────────────────────┤    layout: 'admin', schema: {…} } }
     │                     │                        │
     │   the show page     │  DynamicPageComponent  │
     │◄────────────────────┤    → DynamicShowComponent
```

If the resolver has nothing, Laravel answers **404** and Nuxt renders
`<DynamicErrorPage>` **in place** — the route's own layout stays mounted, only its
content changes — with the real status code still set on the response. Not a fatal
`error.vue` takeover: that would unmount the whole app just to say "not found".

---

## PHP — describing the page

```php
use AriyaTech\DynamicUI\Models\Page\DynamicPage;
use AriyaTech\DynamicUI\enums\LucideIcons;

class ProductPages
{
    public function index(Request $request): DynamicPage
    {
        return DynamicPage::table(
                Product::table(),               // the SAME schema indexTableData sends
                route('api.products.index'),    // where the ROWS come from
                'products',                     // the key they sit under
            )
            ->title(__('Products'))
            ->icon(LucideIcons::Package)
            // Which shell it renders in — 'admin' vs 'customer'. Yours to decide,
            // because the frontend has ONE route for every dynamic page (see below).
            ->layout($request->query('domain') === config('app.admin_domain') ? 'admin' : 'customer');
    }

    public function show(string $id, Request $request): ?DynamicPage
    {
        $product = Product::find($id);

        // null ⇒ the frontend 404s. Never return an empty page for a missing record.
        return $product ? DynamicPage::show($product->show()) : null;
    }

    public function edit(string $id, Request $request): ?DynamicPage
    {
        $product = Product::find($id);

        return $product ? DynamicPage::form($product->form()) : null;
    }
}
```

Seven constructors, one per page type:

| Constructor           | Renders as                          | Needs       |
|-----------------------|-------------------------------------|-------------|
| `::form($form)`       | a `DynamicForm` ([[Forms]])         |             |
| `::tabbedForm($form)` | several forms in tabs               |             |
| `::show($show)`       | a detail page ([[Show-Pages]])      |             |
| `::table($t, $url)`   | rows ([[Tables-and-Cards]])         | `dataUrl`   |
| `::cards($t, $url)`   | the same schema as cards            | `dataUrl`   |
| `::tree($tree, $url)` | a hierarchy ([[Trees]])             | `dataUrl`   |
| `::html($markup)`     | server-authored markup              |             |

Plus fluent `title()`, `description()`, `icon()`, `background()`, `layout()` and
`meta()`.

### The two table endpoints

A resource already has both — `index-data` for the columns, `index` for the rows —
and both are yours. So a rows page carries `dataUrl` (always) plus **either** an
inline `schema` **or** a `schemaUrl`:

```php
// Inline: one round trip, and the schema can depend on the request.
DynamicPage::table(Product::table(), route('admin.products.index'), 'products');

// By URL: hand over the two routes you already have; build nothing.
DynamicPage::tableFrom(
    route('admin.products.tableData'),   // index-data → the COLUMNS
    route('admin.products.index'),       // index      → the ROWS
    'products',
);
```

`::cardsFrom()` and `::treeFrom()` do the same for the other two. Send both a
`schema` and a `schemaUrl` and the inline one wins — so don't, it reads like two
sources of truth.

> **The wrapped schema is unchanged.** `::table()` emits exactly the `table_data`
> that `indexTableData` emits. That is the point: there is one payload shape per
> type, used by both entry points, so a resolved route renders through the same
> component as a hand-routed one and cannot drift from it.

### Why `dataUrl` is a separate argument

A `table_data` schema has never named its own rows endpoint — a hand-written page
supplied it by knowing its own resource. A resolved page has no such knowledge, so
the descriptor carries it. `dataKey` names the response key the rows sit under
(`'products'` for `{"products": {"data": […]}}`); omit it and the frontend finds the
paginated collection itself.

**Trees must be served unpaginated** — the frontend nests the whole flat list
client-side, so a paginated endpoint silently truncates the hierarchy. See [[Trees]].

### Wiring the routes

```php
// config/dynamic-ui.php
'pages' => [
    'enabled'    => true,
    'route'      => '/api/dynamic-page',
    'middleware' => ['api', 'auth:sanctum'],

    'resolvers' => [
        'products'           => [ProductPages::class, 'index'],
        'products/create'    => [ProductPages::class, 'create'],
        'products/{id}'      => [ProductPages::class, 'show'],
        'products/{id}/edit' => [ProductPages::class, 'edit'],
        'terms'              => fn () => DynamicPage::html(view('legal.terms')->render()),
    ],
],
```

Two rules that bite:

1. **Declaration order, first hit wins.** Put concrete paths above placeholder ones,
   or `products/{id}` captures the literal `"create"` out of `products/create`.
2. **`{placeholder}` matches one segment**, never a slash — so `products/{id}` does
   not swallow `products/9/edit`.

A handler receives the placeholders, then the request, and returns a `DynamicPage`
or `null` to fall through to the next pattern.

**Put the endpoint behind your auth middleware.** A resolver can describe any page in
the app, so it should be no more public than the pages it describes.

### Routes that live in the database

A CMS or a per-tenant menu binds its own resolver and ignores the config map:

```php
class DatabasePageResolver implements PageResolver
{
    public function resolve(string $path, Request $request): ?DynamicPage
    {
        $record = CmsPage::where('slug', trim($path, '/'))->first();

        return $record ? DynamicPage::html($record->body)->title($record->title) : null;
    }
}

// The package binds its default with bindIf, so yours wins if registered first.
$this->app->bind(PageResolver::class, DatabasePageResolver::class);
```

---

## Nuxt — turning it on

```ts
// nuxt.config.ts
export default defineNuxtConfig({
  extends: ['@ariyatech/dynamic-ui/nuxt'],
  dynamicUi: {
    // `layout` is only the FALLBACK — the server names the real one per page.
    dynamicPage: { enabled: true, layout: 'dynamic-panel' },
  },
})
```

**Off by default**, because switching it on changes what your app does with every
404. The route is registered **last**, so every real page outranks it.

### If you build your own route table

A host with an `app/router.options.ts` never sees the module's registration —
`routes()` receives the scanned list and returns a *replacement*, so ignoring the
argument drops that route with everything else. Append it yourself:

```ts
// app/router.options.ts
import type { RouterConfig } from '@nuxt/schema'
import { dynamicPageRoute } from '#dynamic-ui-app/dynamic-page/route'

export default <RouterConfig>{
  routes: (_routes) => [
    ..._routes,
    dynamicPageRoute({ layout: 'dynamic-panel' }),   // keep it LAST
  ],
}
```

`dynamicPageRoute()` also takes `path` — narrow it to `/panel/:pathMatch(.*)*` to
scope dynamic pages to one subtree and leave the rest of the app's 404s alone.

### The layout is not fixed here

`layout` on the route is a **fallback**. One route renders every dynamic page in the
app, so anything hardcoded there would wrap an admin table and a customer detail page
in the same shell. The backend sends `layout` on the descriptor and the page applies
it with Nuxt's `setPageLayout()` on every resolve — client-side navigations included,
so moving from an admin screen to a customer one switches shells.

### When you need a slot or a row-action handler

The shipped route component takes no slots and emits nothing, and neither is an
oversight: a component rendered by `<RouterView>` has no parent to take a slot from
or emit to. Write a thin page around the renderer instead:

```vue
<script setup lang="ts">
import { DynamicErrorPage, DynamicPageComponent, useDynamicPage } from '@ariyatech/dynamic-ui'

const route = useRoute()
const { page, state, resolvePage, reload } = useDynamicPage()

await resolvePage('/api/dynamic-page', route.path)
</script>

<template>
  <DynamicPageComponent v-if="page" :page="page" :reload="reload" @dynamic-emit="onAction">
    <template #custom="{ field }">…</template>
  </DynamicPageComponent>
  <DynamicErrorPage v-else :status="state.notFound ? 404 : (state.status ?? 502)" @action="onAction" />
</template>
```

---

## Three things that will save you a debugging session

### A missing page and a broken backend are not the same thing

Only a **404** (or `{"page": null}`) means "no such page". Anything else that fails is
re-raised **with the status the backend gave it** — any `400`–`599` passes straight
through (`401`, `403`, `419`, `422`, `429`, `503`, …); only a request that produced no
usable status at all (DNS, TLS, CORS, a timeout) becomes a `502`. The distinction is deliberate: collapse the two and a
backend outage looks exactly like every URL in your app having been deleted, which is a
page you will not enjoy debugging at 2am.

Keeping the real status matters most for **401**. The resolver sits behind the same auth
middleware as the pages it describes, so an expired session answers 401 — and
`<DynamicErrorPage>` renders a "sign in" button for it (`dynamicPageRoute({ loginPath })`
says where that goes), not a redirect it fires itself. Reported as a 502 it was
indistinguishable from a dead server, and the user got "Bad Gateway" for having been
logged out.

An unrecognised `type` also counts as "no page" — a newer backend deploying before
the frontend is an ordinary state, and a 404 is a far better answer to it than a
blank shell.

### The locale prefix is stripped, and the domain is sent

The path is built from the route's `pathMatch` param, not `route.path`. With
`@nuxtjs/i18n`, `/ar/products` and `/products` therefore both arrive as
`/products` — your resolver patterns never mention a locale.

Alongside it travel `?locale=`, the page's own query string, and **`?domain=`** — the
host the *user* is on. That last one matters more than it looks: your backend cannot
infer it. The `Host` header it receives belongs to the call the frontend made (the
API's own domain), and under SSR the caller is the Nuxt server rather than the
browser. So one app serving `admin.acme.com` and `shop.acme.com` reads
`$request->query('domain')` to tell them apart — and that is usually what decides
both the page and its `layout`.

### `html` pages are sanitized, and you cannot turn that off

Server markup goes through an allowlist sanitizer before `v-html`:

| Dropped                                    | Kept                                  |
|--------------------------------------------|---------------------------------------|
| `<script>`, `<style>`, `<iframe>`, `<svg>`, `<form>` — with their contents | headings, `p`, lists, tables, `a`, `img`, formatting |
| every `on*` handler                        | `class`, `title`, `dir`, `lang`       |
| `style` and `id` attributes                | `colspan`, `rowspan`, `alt`, `width`… |
| `javascript:` URLs — including `java&#115;cript:` and tab-split spellings | `http(s):`, `mailto:`, `tel:`, `/path`, `#anchor` |

This is the same rule the rest of the library follows for a `background` or an
`icon`: the payload is JSON a client can put anything into, so it gets **validated,
never interpolated**. Don't ship markup that depends on inline styles or scripts —
it will silently not appear.

---

The exact JSON: [`NUXT_INTEGRATION.md` §10](https://gitlab.com/ariya-projects/dynamicui/php/-/blob/main/NUXT_INTEGRATION.md).
