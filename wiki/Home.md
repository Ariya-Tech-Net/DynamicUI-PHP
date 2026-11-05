# DynamicUI

Describe your admin UI in **PHP**; the frontend renders it from JSON. Two packages, one
contract:

| Package | What it is | Install |
|---|---|---|
| [`ariya-tech/dynamic-ui`](https://gitlab.com/ariya-projects/dynamicui/php) | Laravel — builds the schema | `composer require ariya-tech/dynamic-ui:v1.1.1` |
| [`@ariyatech/dynamic-ui`](https://gitlab.com/ariya-projects/dynamicui/nuxt) | Nuxt layer — renders it | `npm i "gitlab:ariya-projects/dynamicui/nuxt#1.1.1"` |

They release in **lockstep** — the two version numbers always match. Only the tag prefix
differs: PHP tags are `v`-prefixed (`v1.10.0`), Nuxt tags are not (`1.10.0`, matching
`package.json`). A change to one half means a release of both, so that a pair of tags is
never ambiguous about what belongs together.

The exact JSON they exchange is [`NUXT_INTEGRATION.md`](https://gitlab.com/ariya-projects/dynamicui/php/-/blob/main/NUXT_INTEGRATION.md) — **that file is the contract**. This wiki is the guided tour.

---

## The idea in one screen

```php
// PHP — declare it
class Category extends SearchableModel
{
    public static function table(string $guard = 'admin'): DynamicTable
    {
        return DynamicTable::make()
            ->add(TableColumn::text('name')->cardTitle())
            ->add(TableColumn::toggle('is_active', link: '/admin/categories/:id/toggle'))
            ->add(TableColumn::rating('score'))
            ->add(TableColumn::actions('actions'))
            ->exportUrl(route('admin.categories.export'))
            ->createUrl(route('nuxt_admin.categories.create'), __('Add category'))
            ->editableUrl(route('admin.categories.cell'))
            ->enableCards();
    }
}
```

```vue
<!-- Nuxt — render it -->
<PageTitle :page-title="t('categories.title')" :table-columns="columns" :filters="tableData.filters.tableFilters" />
<BaseTable :table-columns="columns" :table-data="tableData" :table-content="rows" :is-filter-modal-open="open" />
```

Filters, sorting, pagination, export, the create button, row actions, the delete
confirmation and inline editing all come from the schema. Adding a column is a **backend**
change.

---

## Pages

- **[[Getting-Started]]** — install, the HTTP adapter, the one thing you must not do.
- **[[Schema-Classes]]** — the base classes to subclass per resource. Start here.
- **[[Forms]]** — every input type, and what each one actually submits.
- **[[Tables-and-Cards]]** — columns, cell renderers, inline editing, the cards view.
- **[[Trees]]** — hierarchies, drag re-parenting, and why the rows stay flat.
- **[[Show-Pages]]** — read-only detail views: tabs, sections, fields.
- **[[Dashboards]]** — KPI tiles and a widget grid, charts included, with no chart library.
- **[[Dynamic-Pages]]** — one route for every screen: let the backend decide what a URL is.
- **[[Sidebar]]** — the app shell, nav groups, badges, slots.
- **[[Theming]]** — brand colours, dark mode, and the specificity traps.
- **[[Encryption]]** — optional encryption, hidden API paths and replay protection.
- **[[Troubleshooting]]** — the bugs that cost us a day each. Read this one.
- **[[Releasing]]** — cutting a tag.

> **This wiki is mirrored in both repos** (`nuxt/wiki/` and `php/wiki/`) because it
> documents the contract *between* them and neither half makes sense alone. Edit one and
> copy it across, or the two drift and the contract stops being one thing.

---

## The three rules

1. **The backend drives the UI.** A view is a pure function of the JSON. If you find
   yourself special-casing a column in Vue, the schema is missing something.
2. **`core/` never imports a framework.** No `#app`, no `NuxtLink`, no `vue-i18n`.
   Host services (HTTP, i18n, toasts, navigation) arrive through `createDynamicUI()`.
   This is what keeps the library usable outside Nuxt — and it's enforced by grep in CI.
3. **Validate on the server, always.** Every widget bounds what a user can *do*; none of
   them bound what a client can *post*. The request body is JSON. See [[Troubleshooting]].
