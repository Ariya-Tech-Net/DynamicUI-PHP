# Forms

A form is a `DynamicForm` of inputs. Every type is reachable from **`DynamicInput::`** —
you never have to know which class backs which type.

> **Build a resource's form by subclassing `ResourceForm`, not by calling
> `DynamicForm::make()` directly** (see [[Schema-Classes]]). The builder below is
> what that base class calls; using it by hand means re-deriving the create/edit
> ternaries for every resource, which is where they drift. The raw builder stays
> right for a one-off with no create/edit pair.

```php
DynamicForm::make(submitLink: route('admin.products.store'), redirectTo: '/products')
    ->title(__('New product'))
    ->add(DynamicInput::text('name', __('Name')))
    ->add(DynamicInput::emoji('icon', __('Icon')))
    ->add(DynamicInput::phone('phone', __('Phone'))->defaultCountry('SY'))
    ->add(DynamicInput::select('category_id', __('Category'),
          AllowedValuesSelectInput::table(route('admin.categories.search'))));

// The FormRequest derives its rules from the same object — one source of truth.
public function rules(): array
{
    return app(ProductRepository::class)->getForm()->validationRules();
}
```

---

## Every input type

| Factory | `type` | Submits |
|---|---|---|
| `text` / `textarea` / `textEditor` | `string` / `textAria` / `textEditor` | a string (textEditor = HTML) |
| `email` | `email` | a string, `email` rule |
| `password` | `password` | a string, `min:8` |
| `url` | `url` | a string, `url` rule |
| `number` | `number` | a number |
| `date` / `dateTime` / `time` | `date` / `datetime-local` / `time` | a date; `time` is `HH:MM` |
| `boolean` | `boolean` | a bool |
| `color` | `color` | `#rgb` or `#rrggbb` — **regex-validated** |
| `file` / `image` | `file` / `image` | a file (forces `multipart/form-data`) |
| `hidden` | `hidden` | its value, never rendered |
| `select` / `multiSelect` | `select` | the option's **value** |
| `map` | `map` | **two** keys: `latField` + `lngField` |
| **`emoji`** | `emoji` | the glyph itself — `"🍎"` |
| **`rating`** | `rating` | a number |
| **`tags`** | `tags` | `string[]` — deduped chips |
| **`list`** | `list` | an array of scalars — `features[]` |
| **`range`** | `range` | a number |
| **`signature`** | `signature` | a base64 PNG data URL |
| **`phone`** | `phone` | **E.164** — `"+963931234567"` |
| **`emoji`** | `emoji` | the glyph itself — `"🍎"` |
| **`orderableList`** | `orderable_list` | `[{id, index}]` |
| **`customComponent`** | `custom` | anything — the host renders it (see below) |

---

## The ones with a twist

### `phone` — submits E.164, not what was typed

```php
DynamicInput::phone('phone', __('Phone'))
    ->defaultCountry('SY')
    ->onlyCountries(Country::where('enabled', true)->pluck('iso2')->all());
```

What the user types is display-formatted and country-relative (`093 123 4567`,
`+963 93 123 45 67`). Store *that* and the same number lands in your column in half a
dozen shapes: it can't be matched on login, deduped, or handed to an SMS gateway. The
field submits the canonical form.

> `IL` is excluded from the picker **unconditionally**, in both layers — stripped at
> serialisation (from `onlyCountries`, `preferredCountries` and `defaultCountry`) and
> re-filtered by the component. See [[Troubleshooting]] for why both.

### `emoji` — submits the glyph

```php
DynamicInput::emoji('icon', __('Icon'));   // → "🍎"
```

Not `:apple:`, not `U+1F34E`. The value renders anywhere a string renders — a table cell,
a tree node, a show field — with no decoding step and no lookup table to keep in sync.

> **Use a `utf8mb4` column.** MySQL's "utf8" is three bytes per character and cannot hold
> an emoji: the insert either throws or silently truncates the row at the emoji.

### `signature` — how "unchanged" differs from "re-signed"

It submits a base64 PNG data URL. But **on edit, `value` is the stored image's URL**, not
a data URL, and the pad shows it behind a "Sign again" button. Only a freshly-drawn
signature comes back with a `data:` prefix — which is exactly how you tell the two apart:

```php
$sig = $request->validated()['signature'];

if (Str::startsWith($sig, 'data:image/')) {              // re-signed
    $binary = base64_decode(Str::after($sig, 'base64,'));
    Storage::disk('public')->put($p = "sig/{$id}.png", $binary);
    $model->update(['signature_url' => Storage::url($p)]);
}
// else: untouched — the URL came back as-is. Nothing to write.
```

Validate it as a plain `string`. An image rule would fail a form the user never touched.

### `orderable_list` — submits the order, not the items

```jsonc
{ "order": [ {"id": 7, "index": 0}, {"id": 3, "index": 1} ] }
```

The index is **explicit**, not implied by array position — array order survives neither a
PHP associative array nor a queue round-trip reliably, and a sort column is not where you
want to discover that. Persisting is a loop:

```php
foreach ($request->validated()['order'] as $row) {
    Category::whereKey($row['id'])->update(['position' => $row['index']]);
}
```

The rules constrain `id` with `Rule::in` to the items actually offered — without it a
client posts *any* id and that loop writes a position onto a row it was never allowed to
touch.

Reordering is **not drag-only**: every row has move up/down buttons. HTML5 drag-and-drop
does not fire on touch, so a drag-only list is unusable on a phone and unreachable from a
keyboard.

### `customComponent` — the server declares it, the host renders it

The escape hatch. When the library has no built-in for a field, the server still
declares it — in order, with a value — and the host fills a slot:

```php
DynamicInput::customComponent('coverage', __('Coverage'))
    ->component('coverage-map')                 // a tag the host switches on
    ->componentProps(['zones' => $store->zones]) // arbitrary data for it
    ->value($store->area);
```

```vue
<DynamicFormComponent :dynamic-form="form">
  <template #custom="{ input, modelValue, update }">
    <CoverageMap
      v-if="input.component === 'coverage-map'"
      :model-value="modelValue"
      v-bind="input.componentProps"
      @update:model-value="update" />
  </template>
</DynamicFormComponent>
```

Two things it guarantees that a plain host-inserted component cannot:

- **Order** — it renders inline at its position in the server's input list, so a custom
  field sits exactly where `->add()` put it, between two normal fields if that's where it
  was placed.
- **Submit** — whatever the host reports through `update` is written under the field's
  `name` and submitted with the form, like any input.

The slot reaches the field wherever the form is rendered. A **tabbed form** forwards it
into every tab, so the snippet above is unchanged. A **show page's action form** is
rendered by `DynamicShowComponent` itself, so there's no inner form to hand a slot to —
pass it to the show component instead:

```vue
<DynamicShowComponent :show="show">
  <template #custom="{ input, modelValue, update }">
    <CoverageMap
      v-if="input.component === 'coverage-map'"
      :model-value="modelValue"
      v-bind="input.componentProps"
      @update:model-value="update" />
  </template>
</DynamicShowComponent>
```

The value can be anything; the library doesn't interpret it. Validate it in your
FormRequest — client-supplied is client-supplied. (Top-level fields only; not yet
supported inside a repeatable container.)

### `emoji` — submits the glyph

```php
DynamicInput::emoji('icon', __('Icon'));   // → "🍎"
```

A searchable picker (~500 glyphs, inlined — not a 1–2 MB emoji package). Submits the
glyph itself, so it renders in a cell, tree node or show field with no decoding.

> **Use a `utf8mb4` column.** MySQL's "utf8" is three bytes/char and cannot hold an
> emoji — the insert throws or truncates the row at it.

### `list` — the `features[]` field

A column of input rows submitting a plain array of scalars:

```php
DynamicInput::list('features', __('Features'))->value($product->features);
DynamicInput::list('prices', __('Prices'))->itemType(DynamicInputTypes::Number)->maxItems(5);
```

```jsonc
{ "features": ["Fast delivery", "Cold storage", "24/7 support"] }
```

```php
protected $casts = ['features' => 'array'];   // the column is JSON
```

Blank rows are **never submitted** — an empty row is the affordance for typing the next
item, so sending it would put `""` in the column and let `required` pass on a list nobody
filled in. Order is data (rows carry move up/down), and duplicates are kept.

### Three array fields — which one?

`tags`, `list` and `orderableList` all submit arrays. They are not interchangeable:

| | `tags` | `list` | `orderableList` |
|---|---|---|---|
| Submits | `string[]` | array of scalars | `[{id, index}]` |
| UI | chips, typed inline | input rows | drag to reorder |
| For | short keywords | **content** — sentences you edit in place | reordering **existing** records |
| Duplicates | deduped | kept | n/a |
| Order | incidental | **data** | **the whole point** |

`tags` is for values the user **invents**; `suggestions` are hints, not a constraint. When
the options are known, use `multiSelect`.

For all of them, `maxLength` is enforced **per element** server-side — the widget caps what
can be *typed*, but the value is an array in the request body and a client can post a 10MB
string.

---

## Form backdrop

`DynamicForm` and `TabbedForm` both take an optional `background` — a hex colour
or an image URL:

```php
DynamicForm::make($submitLink, '/invoices')->background('#0f172a')
TabbedForm::make($patient->name)->background($clinic->brand_color)
```

Accepted values are a hex colour (`#0f172a`, `#fff`), an absolute `http(s)` URL, a
base64 `data:image/…`, or a root-relative `/img/bg.png`; an image is cover-fitted
and centred. Anything else is ignored and the form keeps its default surface —
the value is validated before it reaches a `style` attribute, never interpolated.
Omit it (or pass `null`) and the key is absent from the payload.

Show pages take the same key with the same rules — see **Show Pages**.

## Containers, repeatable rows, translations

```php
DynamicInputContainer::repeatableWithTranslations(
    name: 'values',
    label: __('Allowed values'),
    inputDefinitions: [...],
);
```

Rows submit as `values[0][field]`, `values[1][field]`, … Containers nest.

---

## Cascading selects

```php
DynamicInput::select('city', __('City'))
    ->fromTable(route('admin.locations.searchCities'))
    ->dependsOn('country', 'country_id');
```

The city select won't query until `country` has a value, and re-queries whenever it
changes. Table **filters** cascade the same way via
`AllowedValuesSelectInput::table(...)->dependsOn(...)`.
