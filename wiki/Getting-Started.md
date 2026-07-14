# Getting Started

## 1. Install

```bash
# Laravel
composer require ariya-tech/dynamic-ui:v1.1.1

# Nuxt — pin a TAG, never a branch
npm i "gitlab:ariya-projects/dynamicui/nuxt#1.1.1"
```

> **Pin a tag, never `#main`.** A branch re-resolves on every fresh install, so two
> developers silently build different code and CI builds a third thing.

## 2. Extend the layer

```ts
// nuxt.config.ts
export default defineNuxtConfig({
  extends: ["@ariyatech/dynamic-ui/nuxt"],   // NOT the bare name
});
```

Extend **`@ariyatech/dynamic-ui/nuxt`**, not `@ariyatech/dynamic-ui`. The bare name
resolves to `core/index.ts`, which re-exports `.vue` files — and jiti cannot load a `.vue`
while reading a layer's config. You get `Unknown file extension ".vue"`.

That one line contributes the alias, the stylesheet, the Tailwind `primary` scale, the
`Dui*` components, `useDark()`, and four plugins (dynamic-ui, toastify, i18n-init,
loading-bar).

## 3. Provide your HTTP adapter

The layer installs the DI plugin. The one thing it cannot know is how your app
authenticates:

```ts
// app/plugins/dynamic-ui-http.ts
import type { DynamicUiHttp } from "@ariyatech/dynamic-ui";

export default defineNuxtPlugin(() => {
  const dynamicUiHttp: DynamicUiHttp = (url, o = {}) => {
    const { api } = usePanelAPI(o.contentType ?? "application/json");
    return api(url, {
      method: o.method, body: o.body, query: o.query,
      responseType: o.responseType, headers: o.headers,
    });
  };
  return { provide: { dynamicUiHttp } };
});
```

Every request the library makes — table rows, select options, delete, inline edit, tree
move — goes through this. Omit it and it falls back to plain `$fetch` against
`runtimeConfig.public.dynamicUi.apiBase`, which is enough for public forms only.

## 4. Do NOT re-register the layer's plugins

The layer already provides `dynamic-ui`, `i18n-init`, `toastify` and
`loading-bar.client`. A host that installs its own `vue3-toastify` on top gets:

```
Cannot redefine property: $toast
```

Delete the host copies. The host supplies **only** the HTTP adapter.

## 5. Do NOT import the vendor stylesheets

```ts
// ❌ delete these from your host
import "vue-multiselect/dist/vue-multiselect.css";
import "@vueform/toggle/themes/default.css";
```

The layer already imports and *themes* them. A second import from the host lands **after**
the layer's stylesheet and re-applies vue-multiselect's own Vue-green to the chips and the
highlighted option. (The overrides are specificity-hardened since 1.1.0, so a stray import
no longer breaks them — but it is dead weight and it *did* cost a day once.)

## 6. Bind dark mode

The host owns the `<html class="dark">` binding, because the layer must not fight your
root component for it:

```ts
// app.vue
const { isDark } = useDark();
useHead({ htmlAttrs: { class: computed(() => (isDark.value ? "dark" : "")) } });
```

## 7. Brand it

Set the `--dui-*` hooks — **not** `--c-primary*` — and nothing else. See [[Theming]].

```css
:root {
  --dui-primary: 240 72 136;         /* RGB channels, so bg-primary/10 still works */
  --dui-primary-light: 243 109 160;
  --dui-primary-dark: 217 18 93;
  --dui-svg-primary: #f04888;
  --dui-color-primary: #f04888;
}
```

---

## A complete table page

```vue
<script setup lang="ts">
import { ref, onMounted, watch } from "vue";
import { BaseTable, PageTitle, useTableData, TableColumns } from "@ariyatech/dynamic-ui";
import type { ITableColumns, TableData } from "@ariyatech/dynamic-ui";

const columns = ref<ITableColumns>();
const tableData = ref<TableData>();
const rows = ref<Record<string, any>>({});
const loading = ref(true);
const filterOpen = ref(false);

async function fetchRows() {
  const res = await myApi("/admin/products", {
    query: {
      filters: JSON.stringify(tableData.value!.filters.tableFilters),
      ...tableData.value!.filters,
    },
  });
  rows.value = res.products.data;
  tableData.value!.totalItems = res.products.total;
  tableData.value!.totalPages = res.products.last_page;
}

onMounted(async () => {
  const meta = await myApi("/admin/products/table-data");
  columns.value = new TableColumns(meta.table_data);
  tableData.value = useTableData({
    sortColumn: columns.value.defaultSort?.column,
    sortDirection: columns.value.defaultSort?.direction,
    perPage: columns.value.perPage,
  });
  await fetchRows();
  // The ONLY refetch trigger. Sorting, paging, filtering and chip-removal all
  // mutate tableData.filters — nothing emits.
  watch(() => tableData.value!.filters, fetchRows, { deep: true });
  loading.value = false;
});
</script>

<template>
  <PageTitle
    :page-title="$t('products.title')"
    :page-description="$t('products.subtitle')"
    :table-columns="columns"
    :filters="tableData?.filters.tableFilters"
    :export-filters="tableData?.filters"
    @filter-button-clicked="filterOpen = true" />

  <BaseTable
    :table-columns="columns"
    :table-data="tableData"
    :table-content="rows"
    :loading="loading"
    :is-filter-modal-open="filterOpen"
    @close-filter-modal="filterOpen = false"
    @dynamic-emit="onRowAction" />
</template>
```

Note what is **absent**: no export button wiring (it comes from `table_data.exportUrl`),
no create button wiring (`createUrl`/`createButtonTitle`), no delete handler
(`deleteButtonClicked` is handled internally). Those are schema, not page code.
