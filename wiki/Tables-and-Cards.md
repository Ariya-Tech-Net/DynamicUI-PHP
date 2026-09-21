# Tables & Cards

> `Model::table()` below is right for a table the **model** owns and every caller sees
> the same way. When the shape depends on **who is asking** — a different action set
> per guard, a column only a super-admin sees — subclass `ResourceTable` instead (see
> [[Schema-Classes]]): a static method has no constructor to take the guard.

## The schema

```php
public static function table(string $guard = 'admin'): DynamicTable
{
    return DynamicTable::make()
        ->add(TableColumn::text('name')->cardTitle()->link('/products/:id'))
        ->add(TableColumn::badge('status')->badgeColors(['active' => BadgeColor::Green]))
        ->add(TableColumn::toggle('is_active', link: '/admin/products/:id/toggle'))
        ->add(TableColumn::rating('score', max: 5))
        ->add(TableColumn::number('price')->editable())
        ->add(TableColumn::actions('actions'))
        ->defaultSort('created_at', 'desc')
        ->perPage(25)
        ->exportUrl(route('admin.products.export'))          // ⇒ the export button
        ->createUrl(route('nuxt_admin.products.create'), __('Add'))  // ⇒ the create button
        ->editableUrl(route('admin.products.cell'))          // ⇒ inline editing
        ->enableCards();                                     // ⇒ a cards toggle
}
```

Everything the page shows — buttons included — comes from here. See [[Getting-Started]]
for the page code.

---

## `type` vs `display_type` — the split that makes this work

- **`type`** decides the **filter** control (and now the inline **editor**).
- **`display_type`** decides the **cell renderer**.

They are independent. A column can filter as a `select` dropdown *and* render as a
coloured pill:

```php
TableColumn::select('status', $options)->badgeColors([...]);   // filter: dropdown, cell: badge
```

### Cell renderers (`display_type`)

`string` · `link` · `badge` · `boolean` · **`toggle`** · **`rating`** · **`image`** ·
`number` · `color` · `date` · `actions`

- **`rating`** — filled stars out of `max`. 3 of 5 ⇒ three gold stars, two gray. Gold, not
  your brand colour: a rating is a universal gold-star convention, and tinting it reads as
  decoration rather than a score.
- **`toggle`** — the same boolean a `boolean` column shows as a Yes/No pill, but flippable.
  Given a `link()`, the cell POSTs `{ value }` there itself and persists with no host
  wiring. The flip is **optimistic and reverted on failure** — a switch left flipped after
  a failed request tells the user their change saved when it didn't. Answer with
  `{ "row": { … } }` and the whole row is adopted, so anything the flip recomputed
  server-side lands with it.
- **`image`** — the cell *is* a picture. Click to view it full size; add `->editable()`
  and clicking uploads a replacement to the table's `editableUrl` as multipart.

  ```php
  TableColumn::imageCell('avatar', trans('users::table.photo'))->editable()
  ```

  **Not the same as `->image($key)`**, which hangs a thumbnail *beside* a text cell and
  leaves the cell text — a frequent source of "the image isn't editable". `imageCell()`
  takes an optional third argument when the URL lives under a different row key.

All three views (rows, cards, tree nodes) render through one component, `DynamicCell`, so a
badge looks the same everywhere and a new `display_type` is a one-file change.

---

## Inline cell editing

```php
->editableUrl(route('admin.products.cell'))     // on the table
->add(TableColumn::number('price')->editable()) // on the columns that opt in
```

A committed cell POSTs exactly:

```jsonc
{ "id": 12, "column": "price", "value": 9.99 }
```

The **editor is derived from the column's `type`** — the same field the filter modal
already uses to pick its control. A `select` column edits through a dropdown of its own
`allowed_values`; a `date` gets a date picker. An editable column needs no extra metadata.

> ### ⚠️ Whitelist the column, server-side
>
> `column` is a **client-supplied string** in a JSON body. Feeding it straight into
> `update([$column => $value])` is a mass-assignment hole wide enough to set *any* column
> on the row — `is_admin`, `password`, `balance`.
>
> ```php
> $editable = collect(Product::table()->columnObjects())
>     ->filter(fn ($c) => $c->editable)
>     ->pluck('search_key');
>
> abort_unless($editable->contains($request->column), 422);
> ```

Selects have a value/text split worth knowing: `search_key` holds the stored **value**
(`0`), `display_key` holds the human **text** (`"ALL"`). The cell renders text; the
dropdown works in values; the **value** is what gets POSTed.

**Answer with the row when the write changed more than the cell.** `{ "row": { … } }` (or
an API Resource's `{ "data": { … } }`) is merged over the row on screen, so an edit that
also moved a line total, a status or the row's own colour stays truthful without a
refetch. `{ "value", "display"? }` updates just the one cell; a bare `{ "message" }`
leaves the optimistic write standing.

---

## Row colours (`_row_color`)

A **row** may carry a reserved `_row_color` hex and that row is tinted with it. It rides
with the data, not the schema — it describes a record, not a column:

```jsonc
{ "id": 7, "name": "Nora Haddad", "active": false, "_row_color": "#FEE2E2" }
```

Only `#rgb` and `#rrggbb` reach the style attribute; anything else is dropped, because a
row is JSON a client can put anything into and `style` is the last place to trust one.

The tint is re-read from the row, so it follows a write: return the updated row from your
`editableUrl` handler or from a toggle's own `link()` target and the colour changes with
the switch that caused it. Return only a message and the row goes on wearing the colour of
the state it just left, until the table refetches.

---

## The cards view

Not a second schema and not a second endpoint. `DynamicCardGrid` is **prop-for-prop
identical to `BaseTable`** and reads the same `table_data` and the same rows — so filters,
sorting, pagination, export and row actions all keep working, and you switch by swapping
the tag:

```vue
<BaseTable v-if="!asCards" v-bind="tableProps" />
<DynamicCardGrid v-else v-bind="tableProps" />
```

`columns.enableCards` tells you whether the backend offers one.

### Card slots

| Method | Where it lands |
|---|---|
| `cardTitle()` | the heading — with `link()`, the **whole card** is clickable |
| `cardSubtitle()` | muted second line |
| `cardImage()` | the hero image (reads `image()`'s key, else the value) |
| `cardBadge()` | a pill in the corner |
| `cardBody()` | a labelled field — **the default for un-slotted columns** |
| `cardFooter()` | a muted line beside the actions |
| `hideFromCard()` | in the table, never on a card |

Because an un-slotted column still renders, **an existing table produces usable cards with
no annotation at all** — the first column is promoted to the title. Declaring slots just
makes it look deliberate.

---

## Row actions

```php
ColumnAction::generateActions($model->id, 'product');   // edit + show + delete
```

`deleteButtonClicked` is a **well-known** emit name: the library opens its own confirm
modal and DELETEs `action.link` for you. Everything else emits `dynamicEmit` for the host.

---

## Export

The button lives on `PageTitle` and renders only when it has a URL — which it now takes
from `table_data.exportUrl` automatically.

> `enableExport(true)` **alone is not enough.** With no URL the frontend has nothing to
> fetch and the button stays hidden. Call `->exportUrl(route(...))`, which sets both.
