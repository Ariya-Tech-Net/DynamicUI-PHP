# Show Pages (read-only detail views)

Describe a detail page in PHP; the frontend renders the header, action buttons, tabs and
sections generically. Same idea as forms and tables — the backend drives the UI.

> **Subclass `ResourceShow`** rather than writing `getDynamicShow()` by hand (see
> [[Schema-Classes]]) — it gives you `sections()` for the one-tab case, so you do not
> have to invent a key and a label for a tab the user never sees as a tab.

```php
public function getDynamicShow(Order $order): DynamicShow
{
    return DynamicShow::make(
            title: "#{$order->reference}",
            subtitle: $order->customer->name,
            icon: LucideIcons::ShoppingBag,
        )
        ->action(ShowAction::link(__('Invoice'), route('admin.orders.invoice', $order)))
        ->action(ShowAction::emit(__('Refund'), 'refundClicked'))
        ->tab(
            ShowTab::make('overview', __('Overview'), LucideIcons::Info)
                ->section(KeyValueSection::make(__('Customer'), [
                    ShowField::text(__('Name'), $order->customer->name)->icon(LucideIcons::User),
                    ShowField::phone(__('Phone'), $order->customer->phone),
                    ShowField::email(__('Email'), $order->customer->email),
                    ShowField::badge(__('Status'), $order->status, BadgeColor::Green),
                    ShowField::money(__('Total'), $order->final_amount),
                    ShowField::rating(__('Rating'), $order->rating, max: 5),
                    ShowField::boolean(__('Paid'), $order->is_paid),
                    ShowField::map(__('Delivery'), $order->lat, $order->lng)->colSpan(2),
                ]))
        )
        ->tab(
            ShowTab::make('items', __('Items'), LucideIcons::Package, count: $order->items->count())
                ->section(TableSection::make(__('Items'), columns: [
                    ShowColumn::make('name', __('Product')),
                    ShowColumn::make('qty', __('Qty')),
                    ShowColumn::make('price', __('Price'))->currency(),
                ], rows: $order->items->toArray()))
        );
}
```

```php
public function show(Order $order)
{
    return $this->jsonResponse(['show' => $this->repository->getDynamicShow($order)]);
}
```

```vue
<DynamicShowComponent :url="`/admin/orders/${id}/show`" @dynamic-emit="onAction" />
```

---

## The four section types

| Section | Renders as | Use it for |
|---|---|---|
| `KeyValueSection` | a grid of labelled values | the facts about the record |
| `ListSection` + `ListItem` | a list of cards | related records with their own actions |
| `TableSection` + `ShowColumn` | a mini table | line items, history, logs |
| `CustomSection` | whatever the host renders | domain-specific visualisations (charts, maps, timelines) |

They share a marker interface (`ShowSection`) and each tags itself with a `type`
discriminator, so the frontend switches on it.

---

## `ShowField` types

`text` · `number` · `money` · `boolean` · `date` · `dateTime` · `email` · `phone` ·
`image` · `color` · `tags` · **`rating`** · `link` · `map` · `badge` · `html`

Modifiers: `->icon()` · `->colSpan()` · `->currency()` · `->badgeColor()` · `->href()`

Notes worth knowing:

- **`boolean`** renders label and value on **one line** (a two-word pill stacked under its
  own label wastes a row and reads as a heading with nothing beneath it).
- **`rating`** is the same gold stars the table cell and the form input use — one component,
  so 3-of-5 looks identical everywhere.
- **`html`** renders **trusted** HTML (`v-html`). It is the counterpart of the `textEditor`
  form input. Never point it at user-submitted content you haven't sanitised.
- **`map`** takes a `{lat, lng}`; it renders a read-only pin, Google when keyed and free
  OSM otherwise.

---

## Actions

```php
ShowAction::link(__('Invoice'), route(...));   // navigates
ShowAction::emit(__('Refund'), 'refundClicked'); // emits — the host handles it
```

A deep leaf's action button reaches the top through `provide`/`inject` (`SHOW_ACTION`), not
by bubbling emits through every section and tab — which is also the pattern the tree uses
for its nodes.

---

## `CustomSection` — the server declares it, the host renders it

The show-page counterpart of the form's `customComponent` field. When the library has no
built-in for a section, the server still declares it — in order — and the host fills a
slot:

```php
CustomSection::make('order-timeline')
    ->title(trans('orders::show.timeline'))
    ->icon(LucideIcons::Clock)
    ->componentProps(['events' => $order->timeline]);
```

```vue
<DynamicShowComponent :show="show">
  <template #custom-section="{ section }">
    <OrderTimeline
      v-if="section.component === 'order-timeline'"
      v-bind="section.componentProps" />
    <SalesChart
      v-else-if="section.component === 'sales-chart'"
      v-bind="section.componentProps" />
  </template>
</DynamicShowComponent>
```

It keeps its **position** in the tab's section list — between two built-in sections if
that is where the server placed it — and works across tabs. Unlike the form's `#custom`
slot, there is no `modelValue`/`update` — show sections are read-only.

A host that needs **both** custom form fields (in action-form modals) **and** custom show
sections provides both slots on the same component:

```vue
<DynamicShowComponent :show="show">
  <!-- Custom show sections -->
  <template #custom-section="{ section }">
    <OrderTimeline v-if="section.component === 'order-timeline'" v-bind="section.componentProps" />
  </template>
  <!-- Custom form fields (action-form modal) -->
  <template #custom="{ input, modelValue, update }">
    <CoverageMap v-if="input.component === 'coverage-map'" :model-value="modelValue"
      v-bind="input.componentProps" @update:model-value="update" />
  </template>
</DynamicShowComponent>
```

---

## Page backdrop

A detail page can carry its own backdrop — a tenant's brand colour, a cover image:

```php
DynamicShow::make($tenant->name, __('Tenant'), $tenant->logo_url)
    ->background('#0b1220')            // or $tenant->cover_url
```

| Value | Result |
|-------|--------|
| `#0b1220`, `#fff` | background colour |
| `https://cdn…/cover.jpg`, `/img/bg.png`, `data:image/png;base64,…` | background image, cover-fitted and centred |
| anything else (`//host/x.png`, `javascript:…`, a bare word) | **ignored** — the page keeps its default surface |

When a backdrop is set the page renders as a padded, rounded panel instead of a
tint bleeding to the viewport edge.

> The frontend **validates** the value before it reaches the `style` attribute
> rather than interpolating it — a raw quote or paren would otherwise close the
> CSS `url()` and let the rest of the string be parsed as further declarations.
> An unrecognised value therefore degrades to the default surface. Same key, same
> rules on `DynamicForm` and `TabbedForm` (see **Forms**).

## Tabs

`DynamicShow` creates an implicit `overview` tab if you call `->section()` without ever
calling `->tab()`. So a single-tab page needs no tab at all:

```php
DynamicShow::make(__('Category'))
    ->section(KeyValueSection::make(__('Details'), [...]));   // one implicit tab
```
