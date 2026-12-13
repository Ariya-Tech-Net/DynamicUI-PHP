# Nuxt Integration — Dynamic Forms & Tables JSON Contract

This document describes the **exact JSON** the API emits for dynamic forms and
tables, and what the frontend must send back. It is the contract between the
Laravel `BaseClasses` toolkit (see [`README.md`](README.md)) and the Nuxt admin.

All payloads come wrapped in the standard `jsonResponse` envelope. The relevant
keys are `data` (forms) and `table_data` (tables).

---

## 1. Endpoints & envelopes

For an admin resource `X`, the conventional endpoints are:

| Purpose            | Returns                                   |
|--------------------|-------------------------------------------|
| `create` / `edit`  | `{ "data": <DynamicForm> }`               |
| `indexTableData`   | `{ "table_data": <DynamicTable> }`        |
| `index`            | `{ "<resources>": <paginated collection> }` (filtered/sorted/paginated) |
| `show`             | `{ "show": <DynamicShow> }` (read-only detail page — §6) |
| `store` / `update` | `{ "message": "...", "id": "...", "redirect_to": … }` (`redirect_to` optional — §2.15) |

`create` and `edit` return the **same** `DynamicForm` shape — `edit` just comes
pre-filled with `value`s.

> Some portal edit pages return a **`TabbedForm`** under `data` instead of a plain
> `DynamicForm` — several independent forms in tabs (e.g. the doctor "edit patient"
> page). Detect it via `data.tabs` and render per §7.

---

## 2. Forms — the `DynamicForm` shape

```jsonc
{
  "submitLink": "https://api.../admin/coupons",   // where to POST/PUT the form
  "redirectTo": "/coupons",                        // SPA route to go to on success —
                                                   // may instead be a LIST to choose from (§2.15)
  "formMethod": "POST",                            // POST (create) | PUT (edit) | GET | DELETE
  "inputs": [ /* Field | Container, in order */ ],
  "formTitle": "Create Coupon",
  "cancelButtonTitle": null,                        // may be null
  "actionButtonTitle": null                         // may be null
}
```

Submit the form to `submitLink` using `formMethod`, sending each field's `value`
keyed by its `name`. On success, navigate to `redirectTo` — or, when that is an
array rather than a string, ask the user which destination they want (§2.15).

### 2.1 Field (`DynamicInput`)

```jsonc
{
  "id": "code",            // unique id (defaults to name)
  "name": "code",          // request key — what you submit
  "label": "Code",
  "type": "string",        // see field types below
  "value": "SAVE10",       // OMITTED when empty (create mode)
  "placeholder": "…",      // OMITTED when not set
  "required": true,        // OMITTED when false → treat absence as "not required"
  "colSpan": 1,            // grid columns the field spans
  "disabled": true,        // OMITTED unless true → render read-only/non-editable (still submitted)
  "helper": "…",           // OMITTED when not set — one line of guidance under the field
  "prefix": "$",           // OMITTED when not set — fixed text inside the box, before the value
  "suffix": "IQD"          // OMITTED when not set — fixed text inside the box, after the value
}
```

> **`helper`, `prefix`, `suffix` are display only.** `helper` (`->helper('…')`) is a
> hint under the field; a validation error replaces it while the error is shown.
> `prefix` / `suffix` (`->prefix('$')`, `->suffix('kg')`) print inside the input box
> beside what the user types — a currency, a unit, a scheme — and are **never part of
> the submitted value**: a price field with `suffix: "USD"` still submits `12.5`. They
> apply to text-like fields (`string`, `number`, `email`, `url`, `tel`, …); a password
> field keeps its reveal button and ignores them. On a `boolean` the helper sits under
> the label, beside the switch.

> **Multi-line fields span the full row.** Since 1.20.0 a `textAria` or `textEditor`
> field is sent with `colSpan: 2` unless the schema set a width itself
> (`->colSpan(1)` keeps it half-width). The frontend just honours `colSpan` as sent.

> **Falsy keys are stripped.** A field that is not required has **no** `required`
> key (not `false`); an empty field has **no** `value`. Always treat a missing
> key as its default.

**Field types** (`type`) → suggested widget:

| `type`     | Widget                          |
|------------|---------------------------------|
| `string`   | text input                      |
| `text`     | text input                      |
| `email`    | email input                     |
| `number`   | number input                    |
| `date`     | date picker                     |
| `datetime-local` | date + time picker        |
| `time`     | time picker (clock; `HH:MM`, no date) |
| `boolean`  | checkbox / switch               |
| `color`    | colour picker                   |
| `file`     | file upload — **any** type; picker shows name + size + a link to the stored file |
| `image`    | image upload — picker shows a thumbnail + full-screen viewer, and accepts images only |
| `textAria` | textarea                        |
| `textEditor` | rich-text / WYSIWYG editor (value is an **HTML string**) |
| `select`   | dropdown (see `SelectInput`)    |
| `map`      | location picker — one map, submits two fields (see `MapInput`, §2.3) |
| `hidden`   | not rendered; submitted with its `value` (e.g. a row's record id) |

> **`textEditor`** renders a rich-text editor (TipTap, Quill, …). Submit the
> editor's **HTML** as the field `value` (a string). Show it back read-only with
> the `html` show-field type (§6.3), which renders trusted HTML.

> **`file` vs `image` — pick the right one.** They submit identically (see below),
> but they are *not* interchangeable in the UI: `image` renders a thumbnail picker
> with a full-screen viewer and **rejects anything that isn't an image**, while
> `file` takes any type and renders a name/size row with a link to the stored file.
> Send `image` only for fields that really are images — a `file` field rendered as
> an image picker silently swallows the PDF the user chose.

> **File uploads (`file`) & multipart.** A `file` field submits the chosen file,
> so the whole form must be sent as `multipart/form-data` (not JSON) whenever any
> `file` is present. The `value` on an existing record is the current file's URL
> — show it as a preview; leaving the input untouched keeps the stored file. This
> also works **inside repeatable containers**: the product **media gallery** is a
> repeatable `media` container whose rows each carry a `file` (image or video), an
> `is_main` toggle (tick one image as the cover) and, for existing rows, a
> **hidden** `id` (`type: "hidden"`) + a `remove` flag. Submit the rows as `media[0][file]`,
> `media[0][is_main]`, `media[0][id]`, `media[0][remove]`, …; the chosen main
> image is mirrored to the product's `image_url` and shown in the product/order
> tables.

### 2.2 Select field (`SelectInput`)

A select is a field with `type: "select"` plus `allowedValues` and optional
`multiple`:

```jsonc
{
  "id": "type",
  "name": "type",
  "label": "Type",
  "type": "select",
  "required": true,
  "colSpan": 1,
  "multiple": false,                 // OMITTED when false; true ⇒ multi-select
  "allowedValues": {
    "type": "static",                // "static" | "table"
    "options": [                     // present for "static"
      { "value": "PERCENTAGE", "text": "Percentage", "value_translations": [], "selectedValue": null },
      { "value": "FIXED",      "text": "Fixed",      "value_translations": [], "selectedValue": null }
    ],
    "search_url": null               // present for "table" (see below)
  }
}
```

**Option source (`allowedValues.type`):**

- `"static"` — render `options` directly. Each option is:
  ```jsonc
  {
    "value": "PERCENTAGE",        // submit this
    "text": "Percentage",         // show this
    "value_translations": [],     // optional per-locale labels (object when present)
    "selectedValue": null,        // when equal to value, this option is pre-selected
    "description": null           // optional — one line under the name when drawn as cards
  }
  ```
  An option is **selected** when `option.value === option.selectedValue`.
  - `"table"` — fetch/search options from an endpoint:
    ```jsonc
    { "type": "table", "options": "categories,id", "search_url": "https://api.../admin/products/search-categories" }
    ```
    Call `search_url` (typically `?keyword=…`) to populate the dropdown; the
    endpoint returns an array of `{ value, text }` option objects. `options`
    (`"table,column"`) is an optional hint.

#### Dependent / cascading selects (`depends_on`)

A `table` select may also carry a `depends_on` array, turning it into a
**cascading** select whose options depend on another input's value — the classic
country → city pair:

```jsonc
{
  "id": "city",
  "name": "city",
  "label": "City",
  "type": "select",
  "allowedValues": {
    "type": "table",
    "search_url": "https://api.../admin/locations/search-cities",
    "options": "cities,id",
    "depends_on": [
      { "input": "country", "param": "country_id" }
    ]
  }
}
```

Each entry is `{ "input": <other field's id>, "param": <query parameter> }`:

- `input` — the `id` of the field this select watches (e.g. the `country`
  select).
  - `param` — the query-string key to send `input`'s current value under when
    calling `search_url` (e.g. `country_id`). When the backend omits it, it
    defaults to the same string as `input`.

Frontend behaviour for a select with `depends_on`:

1. **Don't query** `search_url` until every `depends_on.input` has a value;
   render the select disabled/empty until then.
   2. When **any** watched `input` changes, **reset** this select's current value
      and **re-query** `search_url`, appending one query param per dependency:
      `…/search-cities?keyword=<typed>&country_id=<country's value>`. With several
      entries, send them all (e.g. `?state_id=…&country_id=…`).
   3. The endpoint returns the usual array of `{ value, text }` options, now scoped
      to the parent value(s).

`depends_on` is `null` (or absent) for standalone selects — only present, as a
non-empty array, on cascading ones. It can appear both on form selects and on
table **filter** selects (§3.1 `allowed_values`), so a "city" column filter can
cascade off the "country" column filter the same way.

#### Display: dropdown or cards (`display`)

A single-choice select from **static** options can ask to be drawn as cards instead
of a dropdown — every option on screen at once, its name over its `description`:

```jsonc
{ "type": "select", "name": "plan", "display": "cards", "allowedValues": { "type": "static", "options": [
  { "value": "free", "text": "Free", "description": "One store, community support" },
  { "value": "pro",  "text": "Pro",  "description": "Unlimited stores, priority support" }
] } }
```

| `display`   | Rendered as |
|-------------|-------------|
| *(absent)*  | the dropdown — absent means `"dropdown"`, the only display before 1.20.0 |
| `"cards"`   | a radio group of cards (name + description) |
| `"ui-theme"`| cards that also draw a schematic of each UI theme (§11.11) — the value of each option is a theme slug, and `""` previews the default. The ui-settings screen's theme picker uses it |

PHP: `SelectInput::make(…)->cards()` or `->display('ui-theme')`; an unknown name falls
back to the dropdown on the server. `description` is
`new SelectInputValue(…, description: '…')`. Submission is unchanged — the chosen
option's `value`. A frontend draws cards **only** for a single choice from static
options: a `multiple` select, a `table` source (`search_url`) or a cascading one
(`depends_on`) stays a dropdown whatever `display` says, because there is nothing to
lay out until the user acts. Give a card select the full row (`colSpan: 2`).

### 2.3 Map field (`MapInput`)

A field with `type: "map"`. It renders a **single** map (Leaflet/OpenStreetMap,
Google Maps, Mapbox — your choice) where the user drops/drags a marker or hits a
"use my location" button, but on submit it writes back **two scalar fields** — a
latitude and a longitude — named by `latField` / `lngField`. So the rest of the
form, the validation and the DB columns keep working with plain numbers; only the
editing widget changes.

```jsonc
{
  "id": "location",
  "name": "location",            // the widget's own id (NOT submitted itself)
  "label": "Location (pick on map)",
  "type": "map",
  "required": false,
  "colSpan": 2,                  // a map usually wants the full row
  "latField": "lat",             // submit the chosen latitude under this key
  "lngField": "lng",             // …and the longitude under this key
  "zoom": 13,                    // initial zoom
  "defaultCenter": { "lat": 33.5138, "lng": 36.2765 }, // where the map opens with no marker
  "value": { "lat": 33.51, "lng": 36.28 }              // current marker; OMITTED when unset
}
```

Frontend behaviour:

1. Center the map on `value` when present, otherwise on `defaultCenter` (fall
   back to your own default if both are absent), at `zoom`.
2. Show a draggable marker; optionally offer browser geolocation to drop it on
   the user's position.
3. On every marker move, set the form values **`latField` → lat** and
   **`lngField` → lng** (e.g. `form.lat` / `form.lng`). Do **not** submit a
   `location` key — it's only the widget id.
4. The backend validates the two fields it named (`lat`: numeric `-90..90`,
   `lng`: numeric `-180..180`), so submit them as numbers.

> One map widget therefore maps to two columns. The same JSON drives the
> customer "select your position" picker and the admin store-location picker.

### 2.4 Container (`DynamicInputContainer`)

A group of fields, identified by `type: "container"`. Containers can be
collapsible, **repeatable** (user adds/removes whole rows), and nested.

```jsonc
{
  "type": "container",
  "name": "values",
  "label": "Values",
  "description": null,
  "collapsible": false,
  "defaultExpanded": true,
  "repeatable": true,            // user can add/remove rows
  "groupLabel": "Value",
  "inputs": [
    // For a repeatable container, each row is itself a container:
    {
      "type": "container",
      "name": "values[0]",
      "label": null,
      "repeatable": false,
      "inputs": [
        { "id": "values[0][is_shown]", "name": "values[0][is_shown]", "label": "Shown", "type": "boolean", "required": true, "colSpan": 1 },
        { "type": "container", "name": "values[0][value_translations]", "label": "Translations", "collapsible": true, "defaultExpanded": true, "repeatable": false, "inputs": [ /* keyed fields */ ] }
      ]
    }
    // …one item container per row
  ]
}
```

Rendering rules:

- An element is a **container** iff it has `type === "container"`; otherwise it is
  a field. Recurse into `inputs`.
  - A **repeatable** container renders its child item-containers as removable rows
    and offers an "add row" affordance that clones the row shape. The empty
    (create) state already contains one template row (`name[0]`), so the structure
    is identical between create and edit.
  - Field `name`s are pre-bracketed (`values[0][is_shown]`,
    `values[0][value_translations][en]`), so submitting by `name` yields a nested
    array: `values: [ { is_shown: true, value_translations: { en: "…" } }, … ]`.
  - **Repeatable containers can nest** — a repeatable row may hold another
    `repeatable: true` container, so render add/remove at **each** level. The
    product **pricing tier** uses this: `pricing_tiers[i][features][<lang>]` is a
    repeatable list whose rows each carry one `value` field, so a feature submits
    as `pricing_tiers[i][features][<lang>][j][value]` and yields
    `features: { en: [ { value: "…" }, … ], … }`.

### 2.5 TypeScript types (forms)

```ts
type FieldType = 'string' | 'text' | 'email' | 'number' | 'date' | 'datetime-local' | 'time'
              | 'boolean' | 'color' | 'file' | 'textAria' | 'textEditor' | 'select' | 'map' | 'hidden';

interface LatLng { lat: number; lng: number; }

interface SelectOption {
  value: string;
  text: string;
  value_translations?: Record<string, string> | [];
  selectedValue?: string | null;
}

interface SelectDependency {
  input: string;   // id of the field this select watches
  param: string;   // query-param key to send that field's value under
}

interface AllowedValues {
  type: 'static' | 'table';
  options?: SelectOption[] | string;   // SelectOption[] for static, "table,col" hint for table
  search_url?: string;
  depends_on?: SelectDependency[] | null;  // present ⇒ cascading select (see §2.2)
}

interface DynamicField {
  id: string;
  name: string;
  label: string;
  type: FieldType;
  value?: string | number | boolean | LatLng;   // LatLng for type: "map"
  placeholder?: string;
  required?: boolean;          // absent ⇒ not required
  colSpan?: number;
  disabled?: boolean;          // absent ⇒ editable; true ⇒ read-only (still submitted)
  multiple?: boolean;          // selects only
  allowedValues?: AllowedValues; // selects only
  latField?: string;           // map only — form key to write the latitude to
  lngField?: string;           // map only — form key to write the longitude to
  zoom?: number;               // map only — initial zoom
  defaultCenter?: LatLng;      // map only — center when there's no marker yet
}

interface DynamicContainer {
  type: 'container';
  name: string;
  label: string | null;
  description?: string | null;
  collapsible: boolean;
  defaultExpanded: boolean;
  repeatable: boolean;
  groupLabel?: string | null;
  inputs: Array<DynamicField | DynamicContainer>;
}

// One destination offered after a successful save, when `redirectTo` is a list
// instead of a single URL (§2.15).
interface RedirectOption {
  name: string;   // button label
  url: string;    // where it goes
  icon?: string;  // Lucide name
}

interface DynamicForm {
  submitLink: string;
  redirectTo: string | RedirectOption[];
  background?: string;   // hex colour or image URL (§2.16)
  formMethod: 'GET' | 'POST' | 'PUT' | 'DELETE';
  inputs: Array<DynamicField | DynamicContainer>;
  formTitle: string;
  cancelButtonTitle: string | null;
  actionButtonTitle: string | null;
}
```

---

### 2.6 Orderable list (`type: "orderable_list"`)

A drag-sortable list. The backend sends the ITEMS; the field submits the **order**.

```jsonc
{
  "id": "order",
  "name": "order",
  "type": "orderable_list",
  "label": "Category order",
  "items": [
    { "id": 7, "label": "Drinks",  "description": "12 products", "image": "/img/drinks.png" },
    { "id": 3, "label": "Food",    "description": "40 products" },
    { "id": 9, "label": "Desserts" }
  ],
  // Optional: the saved order. Absent ⇒ `items` order is used as-is.
  "value": [ { "id": 3, "index": 0 }, { "id": 7, "index": 1 }, { "id": 9, "index": 2 } ]
}
```

`label` is the only required key on an item; `description` and `image` are optional.

**What it submits** — an array of `{ id, index }`, index 0-based, in the arranged order:

```jsonc
{ "order": [ {"id": 7, "index": 0}, {"id": 3, "index": 1}, {"id": 9, "index": 2} ] }
```

The index is sent **explicitly** rather than implied by array position. Array order
survives neither a PHP associative array nor a queue round-trip reliably, and a sort
column is not the place to find that out — `row['index']` always means what it says.

Persisting it is a loop:

```php
foreach ($request->validated()['order'] as $row) {
    Category::whereKey($row['id'])->update(['position' => $row['index']]);
}
```

`OrderableListInput::validationRules()` constrains the submitted ids with `Rule::in`
to the items it offered. Without that, a client could post **any** id and the loop
above would happily write a position onto a row it was never allowed to touch.

Reordering is **not** drag-only: every row also carries move up/down buttons. HTML5
drag-and-drop does not fire on touch devices, so a drag-only list is unusable on a
phone and unreachable from a keyboard.

---

### 2.7 Rating (`type: "rating"`)

```jsonc
{ "name": "score", "type": "rating", "label": "Rating",
  "max": 5, "allowHalf": false, "value": 4 }
```

Submits a **number**. `allowHalf` permits `4.5` (the star is half-filled). Clicking the
current score again **clears** it — otherwise a rating is a one-way door and an optional
field can never be emptied once touched.

Stars are gold, not the brand colour (see §3.1). Bound the value server-side:
`RatingInput::validationRules()` emits `max:<max>`, because the widget only ever offers
1..max but the request body is just a number, and nothing stops a client posting 999.

### 2.8 Tags (`type: "tags"`)

```jsonc
{ "name": "tags", "type": "tags", "label": "Tags",
  "suggestions": ["php", "vue"], "maxTags": 5, "maxLength": 50,
  "value": ["laravel", "nuxt"] }
```

Submits an **array of strings** (`tags[0]`, `tags[1]`, …). There is no fixed option set
— the user invents the values; `suggestions` are autocomplete hints, **not** a
constraint. When the options ARE known, use a `multiple` select (§2.2) instead.

Enter or comma commits a chip; Backspace on an empty box deletes the last one. Chips
dedupe case-insensitively (`PHP` and `php` as two chips is never what was meant).
`maxLength` is enforced **per element** server-side — the widget caps what can be typed,
but the value is an array in the request body and a client can post a 10MB string.

### 2.9 Range (`type: "range"`)

```jsonc
{ "name": "discount", "type": "range", "label": "Discount",
  "min": 0, "max": 100, "step": 5, "unit": "%", "value": 20 }
```

Submits a **number** — the same value a `number` input would, with a nicer way to pick
it. Use it when the bounds matter and the exact digit doesn't (a percentage, a radius, a
priority); keep `number` when the user needs to type an exact figure.

`min`/`max` are validated server-side too. The slider can only ever produce an in-range
value, which makes the bounds feel self-enforcing — but it submits a bare number, so the
bounds only exist if the backend has them.

### 2.10 Signature (`type: "signature"`)

```jsonc
{ "name": "signature", "type": "signature", "label": "Sign here",
  "penColor": "#111827", "height": 200,
  "value": "https://cdn.../signatures/12.png" }   // on EDIT: the STORED url
```

Submits a **base64 PNG data URL**:

```jsonc
{ "signature": "data:image/png;base64,iVBORw0KGgoAAAANSUhEUg…" }
```

A data URL rather than a `file`, because a canvas has no file to upload and forcing one
would push the entire form to `multipart/form-data` for this one field. The payload is
~33% larger than the raw bytes — fine for a signature, wrong for a photo.

**Telling "unchanged" from "re-signed" is the whole trick.** On edit, `value` is the
stored image's **URL**, not a data URL, and the pad shows it behind a "Sign again"
button. Only a freshly-drawn signature comes back with a `data:` prefix — so:

```php
if (Str::startsWith($signature, 'data:image/')) {      // re-signed → decode + store
    $binary = base64_decode(Str::after($signature, 'base64,'));
    Storage::disk('public')->put($path = "signatures/{$id}.png", $binary);
    $model->update(['signature_url' => Storage::url($path)]);
}
// else: untouched — the URL came back as-is, nothing to write.
```

Validate it as a plain `string`, not as an image: an unchanged edit submits a URL, and a
stricter rule would fail a form the user never touched.

### 2.11 Phone (`type: "phone"`)

```jsonc
{
  "name": "phone", "type": "phone", "label": "Phone",
  "defaultCountry": "SY",                       // ISO-2 the picker opens on
  "onlyCountries": ["SY", "TR", "AE"],          // [] ⇒ every country
  "preferredCountries": ["SY"],                 // pinned to the top
  "ignoredCountries": ["RU", "IL"],             // removed from the list
  "value": "+963931234567"
}
```

Submits the **E.164** number — `"+963931234567"` — not what the user typed.

That is the whole point of the field. The typed string is display-formatted and
country-relative (`093 123 4567`, `+963 93 123 45 67`), so storing it means the same
phone number lands in the column in half a dozen shapes: it cannot be matched on
login, deduped, or handed to an SMS gateway. Validate it as a canonical string:
`regex:/^\+[1-9]\d{6,14}$/`.

**Country list.** Server-managed via the three arrays above — typically driven from
your own settings table:

```php
PhoneInput::make('phone', 'Phone')
    ->onlyCountries(Country::where('enabled', true)->pluck('iso2')->all())
    ->preferredCountries(['SY']);
```

**`IL` is excluded unconditionally, in both layers.** `PhoneInput::EXCLUDED_COUNTRIES`
filters it out at serialisation — from `onlyCountries`, from `preferredCountries`, and
even from `defaultCountry` — and adds it to `ignoredCountries`; the frontend component
hard-codes the same list and re-filters what it receives. Two layers, because either
one alone is a single forgotten line away from putting it back on screen, and because
an allow-list built from a database table would otherwise reintroduce it the moment
someone inserted a row. Note the frontend must filter `onlyCountries` too: vue-tel-input
ignores `ignoredCountries` entirely when an allow-list is set.

### 2.12 Emoji (`type: "emoji"`)

```jsonc
{ "name": "icon", "type": "emoji", "label": "Icon", "multiple": false, "value": "🍎" }
```

Submits the **glyph itself** (`"🍎"`) — not a shortcode (`:apple:`) or a codepoint. It
renders anywhere a string renders. `multiple: true` allows a short sequence.

> Store it in a **utf8mb4** column. MySQL's "utf8" is three bytes per character and
> cannot hold an emoji — the insert throws or silently truncates the row at it.

### 2.13 Custom (`type: "custom"`)

A field the **server declares** but the **host renders** — an escape hatch for anything
the library has no built-in for.

```jsonc
{
  "name": "coverage",
  "type": "custom",
  "label": "Coverage",
  "component": "coverage-map",              // a free-form tag the host switches on
  "componentProps": { "zones": [ … ] },     // arbitrary data for the host's component
  "value": { "area": "…" }                  // seeds the field; anything JSON-serialisable
}
```

The library renders **nothing** for it. It exposes a scoped `#custom` slot on
`DynamicFormComponent` carrying the input, the current value, and an `update` callback:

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

Two guarantees a plain host-inserted component could not give:

- **Order.** It renders inline at its position in the server-declared input list — a
  custom field sits exactly where `->add()` put it, between two normal fields if that is
  where the server placed it.
- **Submit.** Whatever the host reports through `update` is written to the form data
  under the field's `name` and submitted with the form, like any other input.

The slot reaches a custom field **wherever the form is rendered**, not only in a plain
single form. In a **tabbed form** (§7) every tab body is its own `DynamicFormComponent` and
the slot is forwarded into each one, so pass `#custom` to the outer component exactly as
above. A **show page's action form** (§6.4) is rendered by `DynamicShowComponent` itself,
so there is no inner form for the host to hand a slot to — give it to the show component:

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

The value can be anything, and the library does not interpret it. Validate it in your
FormRequest as the shape you expect — "anything on the wire" is still client-supplied.
(Custom fields render at the **top level** of a form; they are not supported inside a
repeatable container yet.)

### 2.14 List (`type: "list"`)

The classic `features[]` / `names[]` field — a column of input rows that submits a plain
**array of scalars**:

```jsonc
{
  "name": "features",
  "type": "list",
  "label": "Features",
  "itemType": "string",      // "string" (default) | "number" | "email" | "url" | "textAria"
  "minItems": 1,
  "maxItems": 10,
  "maxLength": 255,          // per ROW
  "addLabel": "Add feature", // optional; else the frontend's translated default
  "value": ["Fast delivery", "Cold storage"]
}
```

```jsonc
// submits
{ "features": ["Fast delivery", "Cold storage", "24/7 support"] }
```

**`list` vs `tags` (§2.8)** — they both submit `string[]`, so pick by the content:

| | `tags` | `list` |
|---|---|---|
| UI | chips, typed inline (Enter/comma) | a column of real input boxes, one per row |
| For | short keywords | sentences / content you edit in place |
| Duplicates | deduped | allowed |
| Order | incidental | **data** (rows carry move up/down) |

Blank rows are **not** submitted: an empty row is the affordance for typing the next
item, so sending it would put `""` in the column and let `required` pass on a list the
user never filled in.

`maxLength` is enforced **per element** server-side, and `maxItems` too — the widget caps
what a user can type and how many rows the add button offers, but the value is an array
in the request body and `curl` respects neither.

Cast it on the model — the column is JSON:

```php
protected $casts = ['features' => 'array'];
```

---

### 2.15 Post-submit destination (`redirectTo`)

`redirectTo` answers "where do we go once this saved?" and comes in **two
shapes**:

**A string** — navigate there, as always:

```jsonc
"redirectTo": "/invoices"
```

**An array** — the backend doesn't want to decide, so **ask the user**. Each entry
is a destination; render them as buttons in a modal *after the server confirms the
save*, and always offer **"stay on this page"** as well (dismissing the modal means
exactly that):

```jsonc
"redirectTo": [
  { "name": "Back to invoices", "url": "/invoices",              "icon": "List" },
  { "name": "Add a payment",    "url": "/invoices/91/payments/create", "icon": "CreditCard" },
  { "name": "Create another",   "url": "/invoices/create" }      // icon OMITTED when null
]
```

| Key    | Required | Meaning                             |
|--------|----------|-------------------------------------|
| `name` | yes      | button label                        |
| `url`  | yes      | where the button goes               |
| `icon` | no       | Lucide icon name; OMITTED when null |

**The submit response can override it.** If the `store`/`update` response body
carries a **`redirect_to`**, that wins over the schema's `redirectTo`:

```jsonc
// POST …/admin/invoices  →
{ "message": "Saved", "id": 91, "redirect_to": "/invoices/91" }
```

The schema is built *before* the save, so it can't name a route that depends on
the result — the new record's id, or which branch the save took. `redirect_to`
takes **the same two shapes** as `redirectTo` (a URL, or a list of options), so a
backend can equally answer with a choice. When it's absent, the schema's
`redirectTo` applies as usual.

Rules:

- The prompt opens **only after a successful response** — the record is already
  stored, so every way out of the modal (a choice, ✕, backdrop, Esc) is safe.
- Treat an **empty array**, or one with no usable entries, as "no redirect" and
  simply stay put — never render a button whose `url`/`name` is missing.
- A form submitted **inside a modal** (a `…/form` show action, §6.4) doesn't
  redirect at all, so it never shows the prompt either.
- In a tabbed form, **Save all** (§7.1.2) applies the same precedence per tab and
  uses the first tab that resolved a destination.

PHP:

```php
use AriyaTech\DynamicUI\Models\Form\RedirectOption;

DynamicForm::make($submitLink, [
    RedirectOption::make(trans('invoices::form.back'), route('invoices.index'), LucideIcons::List),
    RedirectOption::make(trans('invoices::form.pay'), route('payments.create', $invoice), LucideIcons::CreditCard),
    RedirectOption::make(trans('invoices::form.again'), route('invoices.create')),
])
// or fluently, on an existing form: ->redirectTo([...]) / ->redirectTo('/invoices')
```

---

### 2.16 Backdrop (`background`)

A form may carry its own **backdrop** — a tenant's brand colour, a watermark behind
a certificate form. It's one optional key, **OMITTED when unset**:

```jsonc
{
  "submitLink": "…",
  "background": "#0f172a",      // or "https://cdn.example.com/paper.png"
  "inputs": [ … ]
}
```

| Value                                | Rendered as                                   |
|--------------------------------------|-----------------------------------------------|
| `"#0f172a"`, `"#fff"`                | `background-color`                            |
| `"https://cdn.example.com/bg.jpg"`   | `background-image`, cover-fitted and centred  |
| `"/img/paper.png"`                   | same (same-origin path)                       |
| `"data:image/png;base64,…"`          | same (inline image)                           |
| anything else                        | **nothing** — the default surface is kept     |

The accepted image sources are exactly the ones §6.0 lists for an `icon`, and the
same two exclusions apply: a protocol-relative `//host/bg.png` quietly leaves the
origin, and `javascript:` is not a URL here.

> **Validate before rendering — do not interpolate.** This value reaches a `style`
> attribute, so a raw `"` or `)` in it would close the `url()` and let the rest of
> the string be parsed as further CSS declarations. Match the colour against a hex
> pattern, match the URL against the allowed schemes, and refuse any candidate
> still containing a quote, paren, backslash or whitespace. A `;` is safe *inside*
> the quoted `url("…")` once those are gone — and must stay allowed, since every
> base64 data URL contains one.

Same key, same rules, in three places: a `DynamicForm` (§2), a `TabbedForm` (§7),
and a `DynamicShow` (§6.7).

In PHP it's a fluent setter on all three:

```php
DynamicForm::make($submitLink, $redirectTo)->background('#0f172a')
TabbedForm::make($patient->name)->background($clinic->brand_color)
DynamicShow::make($tenant->name)->background($tenant->cover_url)
```

### 2.17 Color (`type: "color"`)

```jsonc
{ "name": "brand_color", "type": "color", "label": "Brand colour",
  "allowClear": true, "value": "#1890FF" }
```

Submits a **hex string** (`#rgb` or `#rrggbb`), or `null` when cleared. `allowClear`
(default **true**) shows a "Clear" control — inline and in the picker popover — that
sets the value to `null` instead of forcing a hex fallback; pass
`ColorInput::make(...)->allowClear(false)` to require a value once set.
`ColorInput::validationRules()` accepts `null` whenever `allowClear` is true, regardless
of `required` — otherwise the clear button would submit a value the field itself
rejects.

---

### 2.18 Fill from the server (`fillActions`)

A form may carry buttons that send its **current values** to an endpoint and fill
the form with the answer — **nothing is saved**; the user reviews and submits as
usual. The case it was built for is translation: fill the Arabic, press
**Translate**, and the other languages fill in.

```jsonc
"fillActions": [                     // OMITTED when the form has none
  { "label": "Translate", "url": "https://api…/admin/products/translate", "icon": "Languages" },
  { "label": "Recalculate", "url": "…", "method": "PUT" }   // method OMITTED = POST
]
```

```php
DynamicForm::make($submitLink, '/products')
    ->fillAction(FormFillAction::translate(route('admin.products.translate')))   // "Translate", Languages icon
    ->fillAction('Suggest a description', route('admin.products.suggest'), LucideIcons::Sparkles);
```

**The request** is the same nested JSON body the submit sends
(`{ "name_translations": { "ar": "…", "en": "" }, … }`), minus files — never
multipart. No client-side validation runs first: a translator is exactly the
endpoint called before the required English field has a value.

**The response** is `{ "data": { … }, "message": "…" }`. `data` may be nested like
the request or flat (`{ "name_translations[en]": "…" }`). The frontend walks it
down until a path matches a field and writes that field whole (an array for a
multi-select). **A path matching no field is ignored**, so the endpoint cannot add
fields the schema never declared. Send back only what you changed; whatever is
absent keeps its value. `message` is toasted (default "Form updated"); a 422 shows
its errors inline like a failed submit.

The buttons render in the form's **title row**, beside a second copy of the
submit button (the foot keeps its own), so a long form can be saved or translated
without scrolling. Neither appears in a modal form (`hideTitle`). One request at a
time: the submit buttons and fill actions are disabled while any of them runs.

Copy keys: `ui.filled` ("Form updated"), `ui.fill_failed` ("Could not fill the form.
Please try again.").

### 2.19 Delete from the edit form (`deleteAction`)

An edit form may carry a "Delete" button, so a record can be removed from the screen the
admin is already on instead of only from the table or the show page. Optional; OMITTED
when there is none, and never sent on a create form.

```json
"deleteAction": {
  "url": "https://api.example.test/admin/items/7/destroy", // the DELETE endpoint
  "label": "Remove",                                       // OMITTED ⇒ "Delete"
  "redirectTo": "/items"                                   // OMITTED ⇒ see below
}
```

The frontend asks first, in the same confirmation modal a table's delete uses, then sends
`DELETE` to `url`. Once it succeeds it navigates to `redirectTo`; without one, to the
form's own `redirectTo` when that is a single URL (§2.15), else back.

```php
DynamicForm::make(route('items.update', $item), '/items')
    ->deleteAction(route('items.destroy', $item));

// or, on a ResourceForm — only called for an edit form:
protected function deleteUrl(mixed $model): ?string
{
    return route('items.destroy', $model);
}
```

Plain forms only: a `TabbedForm` (§7) does not render it.

## 3. Tables — the `DynamicTable` shape

`indexTableData` returns:

```jsonc
{
  "table_data": {
    "columns": [ /* Column[] in display order */ ],
    "defaultSort": { "column": "id", "direction": "asc" },
    "perPage": 20,
    "showAllLimit": null,         // offer "All" in rows-per-page, up to N rows (§3.8); null = not offered
    "quickSearch": false,         // a search box in the page header (§3.9)
    "searchable": true,           // true if any column is searchable
    "enableExport": true,         // show an "export to Excel" button
    "exportUrl": "https://…/admin/coupons/export"  // where the button GETs (null when export is off)
  }
}
```

> When `enableExport` is true, show an export button. Clicking it should `GET` the
> `exportUrl` (the resource's **export** endpoint, e.g. `GET /admin/coupons/export`)
> **with the current filter/sort query params** (same shape as the index request,
> §4) and save the returned file — the response is an `.xlsx`
> (`Content-Type: …spreadsheetml.sheet`, `Content-Disposition: attachment`).
> `exportUrl` is `null` whenever `enableExport` is false.

> **Migration note:** `table_data` is now an **object** (`columns` + meta).
> Previously it was a bare array of columns — read `table_data.columns` going
> forward, and use `defaultSort` / `perPage` to seed the table's initial state.

### 3.1 Column

```jsonc
{
  "searchable": true,
  "sortable": true,
  "show_in_table": true,         // false ⇒ filterable but not shown as a column
  "has_action": false,           // true ⇒ this is the row-actions column
  "search_key": "parent_id",     // filter/sort key (OMITTED on a pure actions column)
  "type": "select",              // filter input type (same enum as form field types)
  "display_name": "category",    // column header
  "display_key": "parent_name",  // which key to read the cell value from in each row
  "display_type": "select",      // how to render the cell (defaults to type)
  "allowedSearchMethods": ["equals"],   // operators offered in the filter UI
  "allowed_values": { /* AllowedValues, present for select filters */ },
  "linkAddress": "/categories/:id",     // present ⇒ render cells as links; :field tokens ⇒ that row's field (e.g. :id, :patient_id)
  "image_key": "avatar_url",            // present ⇒ render the cell as an image from this key
  "badge": { "background_color": "#DCFCE7", "text_color": "#166534" },  // present ⇒ badge column (display_type "badge")
  "badge_colors": {                     // optional per-value color map (status badges)
    "active": { "background_color": "#DCFCE7", "text_color": "#166534" },
    "banned": { "background_color": "#FEE2E2", "text_color": "#991B1B" }
  },
  "card_slot": "title",                 // cards view only — where this column lands (§3.4)
  "max": 5,                             // display_type "rating" — star count
  "status_key": "online_status",        // presence dot beside the value, from this row key (§6.0.1)
  "status_labels": { "online": "Online", "offline": "Offline" }, // that dot's tooltip
  "editable": true                      // this cell can be edited in place (§3.5)
}
```

Rendering rules:

- Show a column when `show_in_table` is true. Read each row's cell from
  `display_key` and render according to `display_type` (`boolean` → badge/check,
  `date` → formatted date, `color` → swatch, `select` → label, `badge` → pill, etc.).
  - `image_key` present → render the cell as an avatar/thumbnail from that row key.
  - `max_chars` (v1.30) → a text or link cell, including a labelled link action,
    shows at most this many characters with "…" and the full text as its tooltip.
    Absent ⇒ 50; `0` ⇒ never cut. The record's show page shows the value whole.
  - `display_type: "badge"` → render each cell value as a coloured pill (see
    §3.1.1).
  - `display_type: "rating"` → filled stars out of `max` (default 5). A value of 3
    with `max: 5` renders **three gold stars and two gray**. Gold, not the brand
    colour — a rating is a universal gold-star convention, and tinting it with the
    brand reads as decoration rather than a score. `type` stays `number`, so the
    column still filters and sorts as a number.
  - `status_key` present → a **presence dot** beside the value, read from
    `row[status_key]` — on the bottom corner of the `image_key` avatar when the
    column has one, else just before the value. It decorates ANY column (the name,
    usually) exactly as `image_key` does, and never changes how the value itself
    renders. See §6.0.1 for the values, colours and labels.
  - `display_type: "image"` → a thumbnail, read from `image_key` when the column
    declares one and from `display_key` otherwise. Click to view it full size; add
    `editable` and clicking uploads a replacement instead (§3.6). `type` stays
    `string`, so the column keeps its ordinary filter control.
  - `display_type: "toggle"` → the same boolean a `boolean` column shows as a Yes/No
    pill, but as a **flippable switch**. If the column carries a `linkAddress`, the
    cell POSTs `{ "value": <new> }` to it (with `:id` substituted from the row) and
    persists on its own — the same deal the delete action gets. Without one it emits
    `toggleChanged` and the host saves it. The flip is optimistic and **reverted on
    failure**: a switch left flipped after a failed request tells the user their
    change was saved when it wasn't. `type` stays `boolean`, so it keeps its Yes/No
    filter dropdown. Answer with `{ "row": { … } }` and the **whole row is adopted**,
    exactly as an inline edit's response is (§3.5) — which is how a row's
    `_row_color` (§3.1.2) follows the switch that changed it.
  - `linkAddress` present → wrap the cell in a link, substituting every `:field`
    token with that row's value (`:id` → the row id, `:patient_id` → the row's
    `patient_id`, …). This lets a cell link to a **related** entity's page — e.g.
    an appointments row whose patient name links to `/patients/:patient_id/show`.
    Replace each `:token` with `row[token]` (URL-encoded); drop the link if a
    referenced field is missing/empty.
  - `has_action` column → render the row action buttons (see §3.3). It usually has
    no `search_key`.
  - Build the **filter UI** from `searchable` columns: offer the operators in
    `allowedSearchMethods`, and for `type: "select"` use `allowed_values` (static
    options or a `search_url`-backed remote select). When `allowed_values.depends_on`
    is present, the filter is a **cascading** select — cascade it off the other
    column's filter exactly as a form select does (§2.2): hold off querying until
    the parent filter has a value, and re-query `search_url` with each
    dependency's `param` when it changes.
  - Build the **sort UI** from `sortable` columns (`search_key`).

#### 3.1.1 Badge columns (`display_type: "badge"`)

A badge column renders its cell value as a coloured pill. Colours come as
`{ background_color, text_color }` hex pairs (chosen from a curated, accessible
palette server-side):

- `badge` — the column's **default** pair, always present on a badge column.
  - `badge_colors` — an **optional** map of `cellValue → pair` for value-specific
    colouring (e.g. a status column where `active` is green and `banned` is red).

Per cell, pick the pair as: `badge_colors[cellValue]` when present, otherwise the
column's `badge`. Apply `background_color` to the pill background and `text_color`
to its text:

```jsonc
{
  "search_key": "status",
  "display_name": "Status",
  "display_key": "status",
  "type": "badge",
  "display_type": "badge",
  "badge": { "background_color": "#F3F4F6", "text_color": "#1F2937" },
  "badge_colors": {
    "active":  { "background_color": "#DCFCE7", "text_color": "#166534" },
    "pending": { "background_color": "#FEF3C7", "text_color": "#92400E" },
    "banned":  { "background_color": "#FEE2E2", "text_color": "#991B1B" }
  }
}
```

A badge column is still filterable/sortable like any other (it defaults to the
`equals` filter); `badge`/`badge_colors` only affect how the cell is rendered.

**Badge rendering is driven by `display_type`, not `type`.** A column may keep
`type: "select"` (with `allowed_values`, so its filter stays a dropdown) while
setting `display_type: "badge"` to render the cell as a pill. So a status column
can offer the full translated status dropdown as a filter *and* show coloured
badges in the cells:

```jsonc
{
  "search_key": "status",
  "type": "select",                       // filter = dropdown (uses allowed_values)
  "display_type": "badge",                // cell  = coloured pill
  "allowed_values": { "type": "static", "options": [ /* status options */ ] },
  "badge_colors": {
    "Pending":   { "background_color": "#FEF3C7", "text_color": "#92400E" },
    "Delivered": { "background_color": "#DCFCE7", "text_color": "#166534" },
    "Cancelled": { "background_color": "#FEE2E2", "text_color": "#991B1B" }
  }
}
```

Always switch the cell renderer on `display_type` (so this column renders as a
badge) and build the filter from `type` + `allowed_values` (so it filters as a
select). A value missing from `badge_colors` falls back to `badge`, or a neutral
default when `badge` is absent.

#### 3.1.2 Row colour (`_row_color`)

A **row** — not a column — may carry a reserved `_row_color` key holding a hex string,
and that row's background is tinted with it. Absent, or not a valid hex, and the row
keeps the table's default surface. It is a property of the record, so it is answered
with the rows, never declared on a column:

```jsonc
{
  "data": [
    { "id": 7, "name": "Nora Haddad", "active": true,  "_row_color": "#FEF3C7" },
    { "id": 8, "name": "Omar Saleh",   "active": false }
  ]
}
```

- **Validated, never interpolated.** Only `#rgb` and `#rrggbb` reach the style
  attribute; everything else is dropped. A row is JSON a client can put anything into,
  and a `style` sink is the last place to trust it.
- **It is re-read from the row, so it follows a write.** A cell that writes through
  `editableUrl` (§3.5) or a toggle's own `linkAddress` adopts a `{ "row": { … } }`
  response over the row it is in, so an endpoint that recolours the record on the same
  request recolours it on screen. Answer with only a message and the tint keeps
  describing the state the row has just left, until something refetches the table.
- The same key tints a **show page's** table section, where PHP exposes it as
  `TableSection::ROW_COLOR_KEY` and `->row($cells, $color)` (§6.2).

### 3.2 Search methods (`allowedSearchMethods`)

| Method                 | Meaning            |
|------------------------|--------------------|
| `equals`               | exact match        |
| `contains`             | substring          |
| `starts_with`          | prefix             |
| `ends_with`            | suffix             |
| `higher_or_equal_than` | `>=`               |
| `lower_or_equal_than`  | `<=`               |

### 3.3 Row actions (`ColumnAction`)

Action buttons live in each row's `actions` key (the actions column's
`display_key`), as an array of:

```jsonc
{
  "link": "https://api.../admin/categories/123",
  "emitName": "deleteButtonClicked",  // present ⇒ emit this event instead of navigating
  "iconName": "Trash2",               // Lucide icon name
  "label": "Delete",                  // optional — a labelled action renders as a text link
  "tooltip": "Delete",                // optional — hover text for an ICON-ONLY action (->tooltip())
  "tailwindClasses": "text-danger",   // colour class, for a LIGHT panel
  "darkTailwindClasses": "text-red-400" // the same enum, for dark — see below
}
```

If `emitName` is present (e.g. delete), emit that event and handle it (confirm +
call `link`); otherwise treat `link` as a navigation target.

#### Build them with `hasAction` + `linkAction` — not a URL on the column

**A table's clickable targets belong in an actions column.** Declare the column with
`has_action` and fill each row's cell with `ColumnAction`s; reach for
`ColumnAction::linkAction()` for anything that isn't already covered by the
`deleteAction` / `editAction` / `showAction` helpers. Do **not** hang a URL off the
column itself to make the row navigable.

```php
use AriyaTech\DynamicUI\Models\Table\TableColumn;
use AriyaTech\DynamicUI\Models\Table\ColumnAction;
use AriyaTech\DynamicUI\enums\LucideIcons;
use AriyaTech\DynamicUI\enums\TailwindClasses;

// The column — `actions()` already sets has_action, and turns off sort/search.
TableColumn::actions();
// …or on a column you are building yourself:
TableColumn::text('actions')->hasAction();
```

```php
// The row's cell — an array of actions, in the order they should appear.
'actions' => [
    ColumnAction::showAction($order->id, 'order'),
    ColumnAction::editAction($order->id, 'order'),
    ColumnAction::linkAction(
        link:            route('nuxt_admin.orders.invoice', $order),
        iconName:        LucideIcons::FileText,
        label:           __('Invoice'),
        tailwindClasses: TailwindClasses::TextPrimary,
    ),
    ColumnAction::deleteAction($order->id, 'order'),
],
```

Why this and not a URL on the column:

- **An action is a button; a column is a value.** `has_action` is the one cell shape
  the frontend renders as controls — icon, label, per-mode colour, and the
  `emitName` escape hatch a host needs for delete confirmation or its own handling.
  A URL on a column has none of that: no icon, no colour, no event.
- **A row usually has more than one.** Show, edit, invoice and delete are four
  destinations on one row, and only an actions column can hold four.
- **One renderer, three views.** `DynamicCell` renders the actions cell identically in
  a table row, a card footer and a tree node, so the same schema behaves the same
  everywhere.

`linkAddress` on a column is a **different feature and still correct for what it is**:
it turns the cell's own TEXT into a link to a related entity ("the patient name in this
appointments row links to that patient", §3.1), and it is what a `toggle` cell POSTs to.
It is not the way to give a row its buttons.

#### 3.3.1 The page header's buttons (`createUrl`, `exportUrl`)

`table_data` also drives the buttons in the page header, so a page doesn't hand-wire
them:

```jsonc
{
  "table_data": {
    "createUrl": "/admin/products/create",   // present ⇒ the button renders AND navigates
    "createButtonTitle": "Add product",      // optional label; defaults to "Create"
    "exportUrl": "/admin/products/export",   // present ⇒ the export button renders
    "enableExport": true
  }
}
```

- **create** — the button renders as soon as **either** half resolves: a `createUrl`,
  or a title (from the prop, else the schema). Requiring the title meant a schema that
  declared only a URL — which is the half that actually says "this resource can be
  created" — rendered no button at all, so a correctly configured resource looked
  broken; a label-less button now falls back to the generic **"Create"** (`ui.create`).
  It **always** emits `addButtonClicked`, so a host that opens a modal keeps working;
  it *additionally* navigates when the schema supplies a `createUrl`.
  - A URL still carrying a `:token` is a **template, not a destination** — a tree's
    per-node "add child" link is one (§8.3) — so the header button emits without
    navigating rather than landing on a literal `:id`.
  - This applies to a **tree page's header too**: a tree's schema fills the same
    `createUrl` / `createButtonTitle` fields, and `<DynamicPageComponent>` hands them to
    the same header.
- **export** — the button renders whenever a URL is resolvable. Note `enableExport: true`
  **alone is not enough**: with no `exportUrl` there is nothing to fetch, so the button
  stays hidden. On the PHP side call `->exportUrl(route(...))`, which sets both.

#### 3.3.2 Navigating to a show page

**A row reaches its detail page through its own primary cell, not through a show
button.** The name (or code, or invoice number) *is* the link; a relational cell —
`user_id`, `customer_id` — links to the **related** record's show page the same way.

It is the same mechanism as every other row button: `has_action` on the column, a
`ColumnAction` in the Resource. What makes it read as text rather than a button is
simply a **label with no icon**:

```jsonc
// the row, as the index Resource returns it
{
  "id": 42,
  "name":     [ { "link": "/admin/members/42/show",   "label": "Dr. Sara" } ],
  "customer": [ { "link": "/admin/customers/7/show",  "label": "Acme Ltd"  } ],
  "actions":  [ /* edit, delete — no show button */ ]
}
```

An action with `label` and no `iconName` renders as clickable text in the cell. With
an `iconName` it is a button. Nothing else changes.

```php
// Columns. `->hasAction()` FLUENT, never TableColumn::actions() — see the gotcha below.
TableColumn::text('name', __('Name'))->hasAction(),
TableColumn::text('customer_id', __('Customer'))->displayKey('customer')->hasAction(),
TableColumn::actions(),
```

```php
// Resource. `iconName: null` is what turns the button into a link.
'name'     => [ColumnAction::showAction($this->id, 'member',
                   label: $this->name, iconName: null)],
'customer' => [ColumnAction::showAction($this->customer_id, 'customer',
                   label: $this->customer->name, iconName: null)],
'actions'  => ColumnAction::generateActions($this->id, 'member'),
```

`generateActions()` no longer emits a show button — `$withView` defaults to **false**,
because the primary cell is now the route to the show page and a button beside it is a
second control to the same place. A table that has *not* linked its primary column must
pass `withView: true`, or its rows have no route to their detail page at all.

**Why the relational cell keeps `search_key: "customer_id"`.** `search_key` is what the
table filters and sorts by, so it stays the foreign key — the column still gets its
ordinary filter. Only `display_key` moves, to the key holding the action. That split is
what lets one cell be a working filter *and* a link.

##### Three gotchas, each of which has bitten

- **Use the fluent `->hasAction()`, not `TableColumn::actions()`.** `actions()` sets
  `searchable: false, sortable: false` at construction — applying it to your name column
  costs the table its name search and sort, which is a poor trade for a link. The fluent
  method only sets the flag.
- **Mark it `->cardTitle()` if the resource also renders as cards.** A `has_action`
  column with no `card_slot` is taken as the card's *actions* slot, so a linked name
  column would vanish from the card's heading. An explicit slot wins over that (§3.4).
- **The export follows the label.** A `has_action` column that has a `search_key` is
  treated as a data column by `exportableColumns()`, and `TableExporter` writes the
  action's **label** into the sheet. Without that, the primary column either dropped out
  of the export entirely or arrived as a JSON blob.

#### 3.3.3 The same on a show page

A show page's relational fields follow the same rule — `ShowField::link()`, whose
`href` points at the related record:

```php
ShowField::text(__('Reference'), $order->reference),
ShowField::link(__('Customer'), $order->customer->name,
    route('nuxt_admin.customers.show', $order->customer_id)),
ShowField::link(__('Assigned to'), $order->agent->name,
    route('nuxt_admin.users.show', $order->user_id)),
```

which emits `{ "type": "link", "label": …, "value": …, "href": … }` (§6.3). An external
`href` opens in a new tab; an internal one goes through the SPA router.

**Colour is per mode.** `tailwindClasses` is a light-mode colour, and several of
the enum's values are unusable on a dark panel: `text-gray-900` is near-black on
near-black, and the deep `primary` steps barely separate from the surface. Send
`darkTailwindClasses` alongside it and the frontend applies that one under `.dark`.
Omit it and the light colour applies in both modes — which is the old behaviour, so
nothing changes for a payload that does not send it.

Send the class **unprefixed** (`text-gray-100`, the same enum as the light field);
the frontend adds the `dark:` variant itself. A value that already carries the
prefix is passed through unchanged, so either spelling works.

It is **derived, not required**: `ColumnAction` and `ShowAction` fill it from
`TailwindClasses::dark()` when the caller doesn't pass one, so existing PHP emits a
legible dark mode with no change. `text-primary` maps to nothing on purpose — it is a
CSS variable the frontend already flips per mode. Pass an explicit value to override
the derived one, or `null` to opt out.

> **The colour must be one the layer safelists.** These classes exist only inside an
> API response, where Tailwind's scanner cannot see them, so the layer's
> `tailwind.config.ts` lists the enum explicitly — plain and `dark:`-prefixed. A
> colour outside that list generates no CSS and silently does nothing; adding a new
> one to the PHP enum means adding it there too.

#### 3.3.4 Actions that call their link (`method`)

A row action with a `method` (`POST`, `PUT`, `PATCH`) is **sent**, not followed: a
build's **Retry**, a payment's **Resend receipt**, a request's **Approve**. The cell
calls `link` with that method through the host's `http`, shows the response's
`message` (or the API's error), and the table — or card grid — re-runs its current
query, so the changed row, and any row the call created, are on screen without a
reload.

```php
ColumnAction::linkAction(route('admin.deployments.retry', $id), LucideIcons::RotateCw,
    tailwindClasses: TailwindClasses::TextPrimary800, method: FormMethods::Post)
    ->tooltip(__('Retry'));   // (fluent form: (new ColumnAction(...))->method(FormMethods::Post))
```

```jsonc
{ "link": "https://api.example.com/admin/deployments/7/retry", "iconName": "RotateCw", "method": "POST" }
```

- Absent or `GET` ⇒ an ordinary link, exactly as before 1.25.0.
- There is no confirmation step. A `DELETE` still belongs to `deleteAction()`, which
  asks first (`emitName: deleteButtonClicked`).
- Show-page actions already had `method` (§6); this is the same field on a table row.

### 3.4 Cards — the same table, re-slotted

A cards view is **not a second schema and not a second endpoint**. It reads the same
`table_data` and the same rows as the table; the columns just land in card slots
instead of cells. That is the whole point: filtering, sorting, pagination, export and
row actions keep working untouched, and a page can toggle table ⇄ cards with **no
backend change**.

`table_data` gains one flag, and each column an optional slot:

```jsonc
{
  "table_data": {
    "enableCards": true,          // the resource offers a cards view (show a toggle)
    "columns": [
      { "search_key": "name",   "card_slot": "title",    "linkAddress": "/products/:id" },
      { "search_key": "sku",    "card_slot": "subtitle" },
      { "search_key": "image",  "card_slot": "image", "image_key": "image_url" },
      { "search_key": "status", "card_slot": "badge",    "display_type": "badge" },
      { "search_key": "price",  "card_slot": "body" },
      { "search_key": "stock" },                         // no slot ⇒ card body
      { "search_key": "created_at", "card_slot": "hidden" },  // in the table, not on cards
      { "display_key": "actions", "has_action": true }   // actions ⇒ the card footer
    ]
  }
}
```

| `card_slot` | Where it renders |
|---|---|
| `title` | The card heading. If the column has a `linkAddress`, the **whole card** becomes clickable. |
| `subtitle` | A muted second line under the title. |
| `image` | The card's hero image. Reads `image_key` when present, else the column's own value. |
| `badge` | A pill in the top corner. Uses `badge` / `badge_colors` exactly as a cell does. |
| `body` | A labelled field in the card body. |
| `footer` | A muted line in the footer, beside the actions. |
| `hidden` | Shown in the table, never on a card. |
| *absent* | Falls through to the card body as a labelled field. |

An **explicit `card_slot` wins over the `has_action` shortcut**: a primary column that
links to its own show page (§3.3.2) carries `has_action` and is normally the card's
title, so annotate it `cardTitle()` or it is taken for the card's actions slot and the
card loses its heading.

Because an un-slotted column still renders, **an existing table needs no card metadata
at all** to produce usable cards — the first column is promoted to the title and the
rest become body fields. Declaring slots just makes it look deliberate.

Every value still goes through the same `display_type` dispatch (§3.1), so a badge, a
link or a boolean looks identical on a card and in a row.

---

### 3.5 Inline cell editing (`editableUrl`)

A cell can be edited **in the table**, with no trip to a form. Two flags turn it on —
one on the table, one per column — and one URL takes the result:

```jsonc
{
  "table_data": {
    "editable": true,                          // the resource allows inline edits
    "editableUrl": "/admin/products/cell",     // where a committed cell is POSTed
    "columns": [
      { "search_key": "name",   "type": "string", "editable": true },
      { "search_key": "status", "type": "select", "editable": true,
        "allowed_values": { "type": "static", "options": [ … ] } }
    ]
  }
}
```

Both halves are required: `editable` **and** `editableUrl` on the table, `editable` on
the column. A column with `has_action` is never editable.

**The editor is derived from the column's `type`** — the same field that already tells
the filter modal which control to build, so an editable column needs no extra metadata:

| `type` | Editor |
|--------|--------|
| `select` | a dropdown of the column's own `allowed_values` (`type: "static"`) |
| `date` | a native date picker |
| `number` | a number input |
| anything else | a text input |
| `display_type: "image"` | a file picker — see §3.6 |

The editor **opens on the current value, focused, with the text selected** — type to
replace, arrow to edit. Enter commits, Escape abandons, blur commits: the "click away
saves" a spreadsheet trains people to expect.

> **Send a value the native control can display.** `<input type="number">` and
> `<input type="date">` silently refuse anything they can't parse and render **empty**,
> which looks exactly like the cell's value having been wiped. The frontend normalises
> what it can — grouping separators and unit suffixes are stripped for `number`, and an
> ISO timestamp is cut down to `yyyy-MM-dd` for `date` — and falls back to a plain text
> box when it can't, rather than showing a blank picker. Sending a raw value in the
> column's `search_key` and the pretty one in `display_key` is still the cleanest fix.

#### What gets POSTed

```jsonc
POST /admin/products/cell
{ "id": 42, "column": "status", "value": 3 }
```

- `id` is the row's `id`.
- `column` is the column's **`search_key`**, not its `display_key`.
- `value` is always the stored **VALUE**, never the rendered text. A select column has
  two representations of one cell — `search_key` holds `3`, `display_key` holds
  `"Shipped"` — and sending the text back is what silently blanks the cell.

#### What to answer — the response updates the row

The write is **optimistic**: the cell shows the typed value immediately. What the
response carries is what it ends up showing, so an endpoint that normalises the value,
or changes more of the row than the edited cell, can say so. Three shapes, checked most
specific first:

```jsonc
// 1. The whole updated row — the one to reach for. MERGED over the row in hand, so an
//    edit that also moved a total, a status or a stock count re-renders correctly.
{ "message": "Status updated", "row": { "id": 42, "status": 3, "status_label": "Shipped", "total": 120 } }

// `data` works identically — a Laravel API Resource lands in this shape by itself.
{ "data": { "id": 42, "status": 3, "status_label": "Shipped" } }

// 2. Just the stored value, when nothing else moved. `display` is optional: for a
//    select the text is derived from `allowed_values`, so it is only needed when it
//    can't be.
{ "message": "Saved", "value": 3, "display": "Shipped" }

// 3. Nothing to adopt — the optimistic write stands.
{ "message": "Saved" }
```

`message` is shown as a toast whenever it's present. Answer with a `422` and **its**
message is shown instead, and the cell is **reverted** — a cell still showing the new
value after a failed save is the worst outcome, because the user walks away believing
it stuck.

### 3.6 Image cells (`display_type: "image"`)

A column whose cell is a picture rather than text. Click it to view it full size; make
it editable and clicking **replaces** it, uploading in place.

```jsonc
{
  "table_data": {
    "editable": true,
    "editableUrl": "/admin/users/cell",
    "columns": [
      {
        "search_key": "avatar",
        "display_key": "avatar",
        "display_type": "image",   // the RENDERER — a thumbnail
        "type": "string",          // the FILTER type — unchanged
        "editable": true           // ⇒ click to upload a replacement
      }
    ]
  }
}
```

**Dispatched on `display_type`, not `type`** — the same split `toggle` and `rating`
already use. That is deliberate: the column keeps a `string` type and therefore its
ordinary filter control, and a backend opts in by changing one field on a column it
already has. On the PHP side that is `TableColumn::imageCell('avatar', $label)`, or
`->displayType(DynamicInputTypes::Image)` on a column you already built.

> **`->image($key)` is a different feature, and mixing them up is the usual reason an
> image "isn't editable".** `TableColumn::text('name')->image('photo_url')` hangs a
> small avatar **beside a text cell** and leaves the cell text — so adding `->editable()`
> to it makes the NAME editable, not the picture, because `display_type` never became
> `"image"`. `imageCell()` is the one that makes the cell itself the picture. The two
> compose: `imageCell('avatar', $label, 'avatar_url')` reads the URL from a different
> row key than the column's own.

#### An editable avatar beside the value (`image_editable`)

To change the picture **without** a second column showing it again, make the avatar
beside the name the upload target:

```jsonc
{
  "search_key": "name",
  "display_key": "name",
  "type": "string",
  "image_key": "profile_url",   // the avatar beside the name
  "image_editable": true        // ⇒ click the avatar to upload a replacement
}
```

PHP: `TableColumn::text('name', $label)->image('profile_url', editable: true)`.

- It uploads exactly as an image cell does (below), naming **`image_key`** as the
  column: `id=42&column=profile_url&value=<file>`. So an endpoint that already accepted
  an avatar column accepts this unchanged.
- It is independent of `editable`, which stays the VALUE's editor: the name is not a
  text box unless the column is also `editable`.
- It needs the table's `editableUrl` like every in-place write; without one the avatar
  renders as a plain picture. A row with no avatar yet shows a placeholder that is
  itself the upload button.

- **Which key holds the URL** — `image_key` when the column declares one (so
  `->image('avatar_url')` keeps pointing where it always did), otherwise the column's
  own `display_key`.
- **The URL is validated before it reaches `<img src>`**, by the same rule §6.0 applies
  to an `icon`: absolute `http(s)`, a `data:image/…;base64,…`, or a root-relative path.
  A protocol-relative `//evil.host/x.png` and a `javascript:` URL render nothing.
- **Empty cells still work.** An editable column with no image yet shows a placeholder
  that is itself the upload button, so a row can gain its first image from the table.

#### Uploading

Committing an image uses the **same endpoint and the same three fields** as any other
inline edit (§3.5), sent as `multipart/form-data` — a JSON body silently drops a file:

```
POST /admin/users/cell          Content-Type: multipart/form-data
id=42&column=avatar&value=<the file>
```

**Answer with the stored URL.** The frontend previews the picked file locally while the
request is in flight, then adopts what the response carries — `row` first (merged, as in
§3.5), else `url`, `value`, `data.url` or `data.value`, in that order:

```jsonc
{ "message": "Avatar updated", "url": "/storage/avatars/42.webp" }
```

Without one the cell keeps showing the local preview until the table next refetches,
which is correct but means the row and the cell disagree in the meantime.

---

### 3.7 TypeScript types (tables)

```ts
type ColumnType = FieldType | 'badge';   // tables may render cells as badges

interface BadgePair {
  background_color: string;   // hex, e.g. "#DCFCE7"
  text_color: string;         // hex, e.g. "#166534"
}

interface TableColumn {
  searchable: boolean;
  sortable: boolean;
  show_in_table: boolean;
  has_action: boolean;
  search_key?: string;
  type: ColumnType;
  display_name: string;
  display_key: string;
  display_type: ColumnType;
  allowedSearchMethods: string[];
  allowed_values?: AllowedValues;
  linkAddress?: string;
  image_key?: string;
  badge?: BadgePair;                          // present ⇒ badge column; default pair
  badge_colors?: Record<string, BadgePair>;   // optional per-value pairs (status badges)
  card_slot?: CardSlot;                       // cards view only (§3.4)
  max?: number;                               // display_type "rating" — star count
  status_key?: string;                        // presence dot beside the value (§6.0.1)
  status_labels?: Record<string, string>;     // value → label for that dot
  editable?: boolean;                         // inline editing (§3.5)
}

type CardSlot = 'title' | 'subtitle' | 'image' | 'badge' | 'body' | 'footer' | 'hidden';

interface DynamicTable {
  columns: TableColumn[];
  defaultSort: { column: string | null; direction: 'asc' | 'desc' };
  perPage: number;
  searchable: boolean;

  enableExport: boolean;            // §3.3.1 — export button; needs exportUrl too
  exportUrl?: string | null;
  enableCards?: boolean;            // §3.4 — the resource also renders as cards
  createUrl?: string | null;        // §3.3.1 — page header create button
  createButtonTitle?: string | null;
  editable?: boolean;               // §3.5 — inline cell editing, per table
  editableUrl?: string | null;      // where a committed cell POSTs
}

interface RowAction {
  link: string;
  emitName?: string;
  iconName?: string;
  label?: string;
  tailwindClasses?: string;      // light mode
  darkTailwindClasses?: string;  // dark mode; absent ⇒ the light one applies to both
}
```

---

### 3.8 Show all (`showAllLimit`)

The paginator's rows-per-page select can offer **All**. It is opt-in per table:

```php
DynamicTable::make()->…->allowShowAll();       // up to 1000 rows
DynamicTable::make()->…->allowShowAll(5000);
// ResourceTable subclass:
protected function showAllLimit(): ?int { return 1000; }
```

The table then emits `"showAllLimit": 1000`, and the paginator adds an **All** option
that sends **`per_page: 0`** (§4).

- **Opt-in** because an index endpoint that has never heard of `0` validates
  `per_page` as `min:1` and would answer 422. Only an opted-in table's
  `TableFilter::validationRules()` accepts `0`.
- **Capped** because "All" on a table that grows is one click from a request that
  returns the whole database. `TableFilter::apply()` uses the cap as the page size: a
  table under it comes back as one page, a bigger one keeps paging at the cap — and
  the paginator, which knows the cap, shows those pages and an honest "1 – 1000 of
  4,210" rather than pretending everything fit.
- A `0` from a table that did NOT opt in (or a caller that skipped validation) is
  served as the default page of 20 — never `paginate(0)`, which Laravel silently turns
  into the model's own per-page.

A host that answers `index` without `TableFilter` must treat `per_page: 0` the same way
before setting `showAllLimit`.

### 3.9 Quick search (`quickSearch`)

A search box in the page header — one input instead of opening the filter modal. Opt-in
per table:

```php
DynamicTable::make()->…->quickSearch();
// ResourceTable subclass:
protected function quickSearch(): bool { return true; }
```

The table emits `"quickSearch": true`; the frontend shows the box and, debounced, sends
the term as **`search`** in the filter request (§4), back on page 1. Empty clears it.

Server side (`TableFilter::apply()`):

- The term is matched with `LIKE %term%`, **OR-ed across the searchable text columns**
  (`searchable` + a `search_key`, of type string / text / email / url / phone / textarea
  / text editor), in its own where-group — so it ANDs with any column filters rather
  than widening past them.
- LIKE's wildcards in the term are escaped (`50%` finds "50%"), the term is capped at
  100 characters, and column names go through the grammar's `wrap()`.
- A table that did NOT opt in ignores `search` entirely — it is never half-applied.

A host that answers `index` without `TableFilter` must implement the same matching
before setting `quickSearch`.

## 4. The filter request (what the frontend SENDS to `index`)

The `index` endpoint validates and applies this payload:

```jsonc
{
  "filters": [
    { "column": "status",       "method": "equals",               "value": "active" },
    { "column": "final_amount", "method": "higher_or_equal_than",  "value": 100 }
  ],
  "sort_column": "created_at",
  "sort_direction": "desc",       // "asc" | "desc"
  "per_page": 20,                 // 0 = "All", only for a table with showAllLimit (§3.8)
  "current_page": 1,
  "search": "ahmed"               // quick search, only for a table with quickSearch (§3.9)
}
```

- `filters` may also be sent as a JSON-encoded string; the API decodes it.
  - Only `column`s present in `table().columns` are honoured; unknown columns and
    empty `value`s are ignored. `method` must be one of the column's
    `allowedSearchMethods`.
  - Seed `sort_column`/`sort_direction` from `defaultSort` and `per_page` from
    `perPage`. The paginator uses `current_page` as its page parameter.

The `index` response is a standard Laravel paginated collection (data + pagination
meta) under the resource key (e.g. `categories`, `coupons`, `products`).

---

## 5. Rendering checklist

**Form:**
1. Render `formTitle`; iterate `inputs` in order.
   2. For each element: `type === "container"` → recurse; else render the field by `type`.
   3. Selects: resolve `allowedValues` (`static` → `options`; `table` → fetch `search_url`).
   4. Cascading selects (`allowedValues.depends_on`): watch each `input`, defer the
      first query until its parents have values, and on parent change reset + re-query
      `search_url` with each dependency's `param` (§2.2).
   5. Repeatable containers: render item-containers as rows with add/remove.
   6. Submit `value`s by `name` to `submitLink` via `formMethod`; on success go to
      the response's `redirect_to` if it sent one, else `redirectTo` — and when
      that value is an array, prompt for the destination instead (§2.15).

**Table:**
1. Read `table_data.columns`; seed sort/paging from `defaultSort`/`perPage`.
   2. Render columns where `show_in_table`, using `display_key` + `display_type` (+ `image_key`/`linkAddress`).
      For `display_type: "badge"`, render the cell as a pill, picking `badge_colors[value]` or falling back to `badge` (§3.1.1).
   3. Build filter controls from `searchable` columns (`allowedSearchMethods`, `allowed_values`);
      cascade `allowed_values.depends_on` filters off their parent filter (§3.1).
   4. On filter/sort/page change, POST the §4 payload to `index` and re-render rows + actions.

---

## 6. Detail pages — the `DynamicShow` shape

A resource's `show` endpoint returns a **read-only** detail page describing
itself: a title, top-level action buttons, and a set of **tabs**, each holding
**sections** (key/value panels, lists, tables). It's the show-page counterpart of
`DynamicForm`/`DynamicTable`.

```jsonc
{
  "show": {
    "title": "John Doe",
    "subtitle": "Customer",          // OMITTED when null
    "icon": "User",                  // Lucide name OR an image URL (§6.0), OMITTED when null
    "actions": [ /* ShowAction[] — page-level buttons, OMITTED when empty */ ],
    "tabs": [ /* ShowTab[] */ ]
  }
}
```

> Like everywhere else in this contract, **null/empty keys are stripped** — treat
> a missing key as its default. A page with one tab (e.g. a coupon) carries a
> single `tabs` entry keyed `"overview"`; render it without a tab bar.

### 6.0 `icon`: a Lucide name **or** an image URL

Every `icon` on a detail page — the page header, a tab, an action, a section, a
list item, a field — accepts **either**:

| Value                                  | Rendered as                    |
|----------------------------------------|--------------------------------|
| `"User"`, `"ShoppingCart"`             | the Lucide glyph of that name  |
| `"https://cdn.example.com/logo.png"`   | `<img src>`                    |
| `"/img/globe.svg"`                     | `<img src>` (same-origin path) |
| `"data:image/png;base64,…"`            | `<img src>`                    |

That's what lets a page show an uploaded category icon or a tenant's logo where a
generic glyph would do. Decide by the **shape of the value**: absolute `http(s)`,
an inline `data:image/…`, or a leading `/` ⇒ image; otherwise look the name up.

Anything that is neither — `"javascript:…"`, a protocol-relative `"//host/x.png"`
that quietly leaves the origin, a name that isn't a real icon — must render
**nothing**. The payload is JSON a client can put anything into, so the renderer
decides what it accepts rather than trusting the string.

In PHP the icon fields are typed `LucideIcons|string|null`, so pass the enum case
or the URL:

```php
ShowTab::make('overview', trans('customer::show.overview'), LucideIcons::User)
DynamicShow::make($tenant->name, trans('tenant::show.tenant'), $tenant->logo_url)
```

### 6.0.1 Presence dot (`status` / `status_key`)

A small dot hung **beside** a value to say whether that person is online — the same
add-on everywhere, built by `->onlineStatus()` on the thing it decorates:

| Where                         | Payload key                    | Dot sits              |
|-------------------------------|--------------------------------|-----------------------|
| table / card / tree column    | `status_key` (row key)         | on the `image_key` avatar's corner, else before the value (§3.1) |
| show-table column (§6.2)      | `status_key` (row key)         | before the cell value |
| show field (§6.3)             | `status` (the value itself)    | before the value      |
| show page header              | `status` (the value itself)    | on the header avatar's corner, else before the title |

| Value                               | Dot                    |
|-------------------------------------|------------------------|
| `online` (or `true`, `1`, `active`) | green, **pinging**     |
| `away` (or `idle`)                  | yellow, **pinging**    |
| `busy` (or `dnd`)                   | red, **pinging**       |
| `offline`, `false`, `0`, `null`, anything else | gray, still |

Anything unrecognised reads as **offline** rather than rendering nothing, so a boolean
`is_online` flag works without conversion. Fixed traffic-light colours, not the brand
(a pink "online" dot reads as decoration); the ping honours `prefers-reduced-motion`.
The dot's tooltip is `status_labels[<raw value>]`, else `status_labels[<status>]`,
else the host's `ui.status_<status>` translation, else English — the backend sends
`status_labels` translated for the request's locale.

```php
TableColumn::text('name', 'Name')->image('photo_url')->onlineStatus('online_status');
ShowField::text('Name', $user->name)->onlineStatus($user->is_online);
DynamicShow::make($user->name, icon: $user->photo_url)->onlineStatus($user->is_online);
// a row value from a timestamp: ≤5 min ⇒ online, ≤30 min ⇒ away, else offline
'online_status' => OnlineStatus::fromLastSeen($user->last_seen_at)->value,
```

### 6.1 ShowTab

```jsonc
{
  "key": "orders",                   // stable id
  "label": "Orders",
  "icon": "ShoppingCart",            // Lucide name or image URL (§6.0), OMITTED when null
  "count": 12,                       // small count badge on the tab; OMITTED when null
  "sections": [ /* Section[] */ ]
}
```

### 6.2 Sections

Every section is tagged with a `type` discriminator and an optional `title`/`icon`.
Four types:

**`key_value`** — a grid of labelled values (the classic "details" panel):

```jsonc
{
  "type": "key_value",
  "title": "Contact",
  "icon": "User",
  "columns": 2,                      // grid-width hint
  "fields": [ /* ShowField[] — see §6.3 */ ]
}
```

**`list`** — a list of cards (e.g. a customer's addresses):

```jsonc
{
  "type": "list",
  "title": "Addresses",
  "icon": "MapPin",
  "emptyText": "No addresses yet",   // show when items is empty
  "items": [
    {
      "title": "Home",
      "subtitle": "12 Main St",      // OMITTED when null
      "icon": "Home",                // OMITTED when null
      "fields": [ /* ShowField[] — OMITTED when empty */ ],
      "actions": [ /* ShowAction[] — per-item buttons, OMITTED when empty */ ]
    }
  ]
}
```

**`table`** — a static inline table (e.g. order line items). Unlike a
`DynamicTable` (§3) it isn't filterable/paged — rows are embedded:

```jsonc
{
  "type": "table",
  "title": "Items",
  "icon": "Package",
  "emptyText": "No items",
  "columns": [
    { "key": "order_number", "label": "Order #", "type": "link", "link": "/orders/:id/show" },
    { "key": "image_url",    "label": "Image",   "type": "image" },
    { "key": "unit_price",   "label": "Unit price", "type": "money", "currency": "SP" },
    { "key": "total",        "label": "Total",   "type": "money", "currency": "SP", "emitName": "priceClicked" },
    { "key": "status",       "label": "Status",     "type": "badge",
      "badge_colors": { "Delivered": { "background_color": "#DCFCE7", "text_color": "#166534" } } }
  ],
  "rows": [
    { "id": "9f2c…", "order_number": "#ORD-1", "image_url": "https://…/p.jpg", "unit_price": 19.9, "total": 39.8, "status": "Delivered" }
  ],
  "actions": [ /* ShowAction[] — table-level buttons, OMITTED when empty */ ],
  "sortableColumns": ["order_number", "total"], // OMITTED ⇒ every column sortable; [] ⇒ sorting off
  "sort_url": null                   // OMITTED/null (default) ⇒ sort `rows` client-side; a URL ⇒ re-fetch instead (see below)
}
```

Each row is an object keyed by column `key`; render the cell by the column's
`type`. Rules:

- **`badge` column** → colour the cell from `badge_colors[cellValue]` (same rule
  as §3.1.1).
- **`link` column** → `link` is a URL **template**; wrap the cell in an anchor,
  substituting `:id` with the row's `id` (exactly like a table's `linkAddress`,
  §3.1). So a `link` column needs each row to carry an `id`.
- **`money` column** → format the amount and append the column's `currency`
  (e.g. `"39.80 SP"`), exactly like a `money` field (§6.3). `currency` is a
  string on the column, not the row.
- **`image` column** → the cell value is an image URL; render it as a thumbnail
  (same as an `image` field, §6.3).
- **`emitName` (on any column)** → the cell is **interactive**: on tap, emit the
  event named `emitName` with the row's **raw value** for this column `key` as
  the payload (e.g. `emit("priceClicked", row.total)`) — instead of, or in
  addition to, rendering it. The frontend handles the event (open a modal, edit
  inline, …). Columns without `emitName` are display-only.
- Rows may carry extra keys (e.g. `id`) not listed in `columns` — they're not
  rendered as cells; use them for the `link` substitution / navigation.

**Sorting a table section** — clicking a sortable column header toggles asc/desc:

- `sortableColumns` gates which column `key`s show the sort control. OMITTED ⇒
  every column is sortable; `[]` ⇒ none are (the header renders as plain text).
  An `actions`-typed column is never sortable regardless of this list.
- `sort_url` decides WHERE the sort happens:
  - **OMITTED or `null` (default)** — the frontend sorts the already-embedded
    `rows` itself; nothing is fetched.
  - **set** — a click GETs `sort_url` with `?sort_column=<key>&sort_direction=asc|desc`
    and expects back `{ "rows": [ /* same row shape */ ], "columns": [ /* optional */ ] }`.
    `rows` replaces the section's rows; `columns` is optional and, if present,
    replaces the columns too (omit it to just re-sort without touching column
    metadata). This is the show-table equivalent of a `DynamicTable`'s
    `sort_column`/`sort_direction` (§3.1) — same query param names, but scoped
    to this one section instead of driving a full paged fetch.

**`custom`** — a section the **server declares** but the **host renders** (the
show-page counterpart of the form's `type: "custom"` field, §2.13):

```jsonc
{
  "type": "custom",
  "title": "Timeline",                // OMITTED when null — the host can render its own
  "icon": "Clock",                    // OMITTED when null
  "component": "order-timeline",      // a free-form tag the host switches on
  "componentProps": { "events": [ … ] } // arbitrary data for the host's component; OMITTED when empty
}
```

The library renders **nothing** for it. It exposes a scoped `#custom-section` slot
on `DynamicShowComponent` carrying the section object:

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

It keeps its **position** in the tab's section list — a custom section sits exactly
where `->add()` put it, between two built-in sections if that is where the server
placed it — and works across tabs. Use it for domain-specific visualisations
(charts, maps, timelines, …) the library has no built-in for. Unlike the form's
`#custom` slot, there is no `modelValue`/`update` — show sections are read-only.

> The `#custom` slot (for action-form modal fields, §2.13) and the `#custom-section`
> slot (for show-page sections) are independent — a host that needs both provides both.

#### Registering instead of forwarding (1.13.0)

A slot has to be forwarded by whatever renders the page, which means a host page
per portal whose only job is passing it down. Register the components once
instead:

```ts
createDynamicUI({
  customComponents: { TeethSelector, TeethChart },
})
```

`DynamicFormInput` and `DynamicShowComponent` then resolve them directly, so a
screen carrying a custom widget can be a plain resolved page (§10) with no host
wrapper at all.

- A slot still **wins** where one is given, so this is additive.
- Lookup ignores case and separators: `TeethChart`, `teeth-chart` and
  `teeth_chart` are one key. Worth knowing, because a spelling mismatch renders
  **nothing** and an absent custom component looks exactly like a field the
  schema chose to omit.
- In the Nuxt layer, provide `$dynamicUiCustomComponents` from a plugin — the
  same seam as `$dynamicUiHttp`. It is read lazily, because layer plugins run
  before host plugins.

### 6.3 ShowField (a labelled value)

```jsonc
{
  "label": "Email",
  "value": "john@x.com",
  "type": "email",                   // render type, see table below
  "icon": "Mail",                    // OMITTED when null
  "badge": { "background_color": "#DCFCE7", "text_color": "#166534" }, // when type = badge
  "href": "https://…",               // when type = link
  "currency": "SP",                  // when type = money — append to the formatted amount
  "status": "online",                // presence dot before the value (§6.0.1), OMITTED when unset
  "status_labels": { "online": "Online" }, // that dot's tooltip
  "colSpan": 1
}
```

> **A relational field is a `link`, by default.** `user_id`, `customer_id` and the like
> point at a record that has its own show page, so send the related record's name as the
> `value` and its show route as the `href` — the same rule a table's relational cell
> follows (§3.3.2/§3.3.3). `ShowField::link($label, $value, $href)` builds it, and
> `->href()` upgrades any existing field. An external `href` opens in a new tab; an
> internal one goes through the SPA router.

| `type`     | Render as                                            |
|------------|------------------------------------------------------|
| `text`     | plain text                                           |
| `number`   | number                                               |
| `money`    | formatted amount with the `currency` appended (e.g. `19.90 SP`) |
| `boolean`  | **localized** yes/no · check/cross (`value` is a real bool — render the label with your i18n yes/no, never a hard-coded "Yes"/"No") |
| `date`     | formatted date                                       |
| `datetime` | formatted date + time                                |
| `badge`    | coloured pill using `badge` (`background_color`/`text_color`) |
| `link`     | anchor to `href`, showing `value`                    |
| `image`    | image/thumbnail from the `value` URL                 |
| `email`    | `mailto:` link                                       |
| `phone`    | `tel:` link                                          |
| `color`    | colour swatch from the `value` hex                   |
| `tags`     | `value` is a string array → render as chips          |
| `html`     | render `value` as trusted HTML                       |
| `map`      | read-only map pin; `value` is `{ lat, lng }` (null ⇒ hide the map) |

> **`map`** (read-only) is the show-page counterpart of the `map` form field
> (§2.3): render a small non-editable map centered on `value.lat`/`value.lng`
> with a marker. Used for the order delivery location and the driver's last
> known position.

### 6.4 ShowAction (a button)

Same semantics as a table row action (§3.3): **emit** an event or **link** to a
URL. Used at the page top, on a list item, or on a table.

```jsonc
{
  "label": "Delete",
  "icon": "Trash2",                  // Lucide name or image URL (§6.0), OMITTED when null
  "emitName": "deleteButtonClicked", // present ⇒ emit this event (confirm, call, refresh)
  "link": "https://…",               // present ⇒ navigate / call
  "method": "POST",                  // optional HTTP method for a link call
  "tailwindClasses": "text-danger",  // colour class, for a LIGHT panel
  "darkTailwindClasses": "text-red-400" // the same enum, for dark — see §3.3
}
```

If `emitName` is present, emit it and handle it on the frontend; otherwise treat
`link` as the target (using `method` when given).

> **Actions that open a form.** A `link` (with no `method`, or `GET`) pointing at
> a `…/form` endpoint returns `{ data: DynamicForm }` rather than a page — open
> that form in a **modal** and submit it to the form's own `submitLink`. This is
> how the order page's **Assign driver** (`…/assign-driver/form`) and **Change
> status** (`…/status/form`) buttons work: tap → fetch the form → show modal →
> submit → refresh. A `link` with `method: POST` (e.g. **Accept**/**Reject**) is
> instead called directly, no form.

> **Re-fetch after an action.** Any action that CHANGES the record (a `method`
> link, or an action form that submitted) must be followed by a fresh `GET` of the
> **show endpoint** — otherwise the page keeps rendering the state it had before
> the action, and a status badge or a `count` silently lies. Actions the frontend
> handles itself (`emitName`) are the host's to refresh once its own call resolves.

> **The open tab lives in the URL hash.** `…/orders/91/show#items` selects the
> `items` tab, so a reload comes back to it — and an action that navigates away
> carries it along, which is how **Edit** opens the same tab of the edit form
> (§7). A key the destination doesn't have falls back to its first tab.

### 6.5 TypeScript types (show)

```ts
type ShowFieldType = 'text' | 'number' | 'money' | 'boolean' | 'date' | 'datetime'
                   | 'badge' | 'link' | 'image' | 'email' | 'phone' | 'color' | 'tags' | 'html' | 'map';

interface ShowField {
  label: string;
  value?: unknown;
  type: ShowFieldType;
  icon?: string;            // Lucide name
  badge?: BadgePair;        // when type = 'badge' (see §3.4)
  href?: string;            // when type = 'link'
  currency?: string;        // when type = 'money' — append to the formatted amount
  colSpan?: number;
}

interface ShowAction {
  label: string;
  icon?: string;
  emitName?: string;        // present ⇒ emit; else use link
  link?: string;
  method?: 'GET' | 'POST' | 'PUT' | 'DELETE';
  tailwindClasses?: string;      // light mode
  darkTailwindClasses?: string;  // dark mode; absent ⇒ the light one applies to both
}

interface ShowColumn {
  key: string; label: string; type: ShowFieldType;
  link?: string;                        // ':id' URL template for type 'link' (substitute row.id)
  badge_colors?: Record<string, BadgePair>;
  currency?: string;                    // for type 'money' — append to the formatted amount
  emitName?: string;                    // if present, tapping the cell emits this event with the row's raw value for `key`
}

type ShowSection =
  | { type: 'key_value'; title?: string; icon?: string; columns: number; fields: ShowField[] }
  | { type: 'list';  title?: string; icon?: string; emptyText?: string;
      items: Array<{ title?: string; subtitle?: string; icon?: string; fields?: ShowField[]; actions?: ShowAction[] }> }
  | { type: 'table'; title?: string; icon?: string; emptyText?: string;
      columns: ShowColumn[]; rows: Array<Record<string, unknown>>; actions?: ShowAction[];
      sortableColumns?: string[]; sort_url?: string | null }
  | { type: 'custom'; title?: string; icon?: string; component: string; componentProps?: Record<string, any> };

interface ShowTab { key: string; label: string; icon?: string; count?: number; sections: ShowSection[]; }

interface DynamicShow { title: string; subtitle?: string; icon?: string; background?: string; actions?: ShowAction[]; tabs: ShowTab[]; }
```

### 6.6 Rendering checklist (show)

1. Render `title`/`subtitle`/`icon` and the page `actions` (§6.4). Paint the
   optional `background` behind the page (§6.7) — validated, never interpolated.
2. Render the `tabs` bar (skip it when there's a single tab); show each tab's
   `label`/`icon` and its `count` badge when present. Open the tab named in the
   URL hash (else the first), and keep the hash in step as the user switches.
3. For the active tab, render each section by `type`:
   - `key_value` → a `columns`-wide grid of `fields`; render each field by its
     `type` (§6.3), with its `icon`.
   - `list` → cards from `items` (title/subtitle/icon, inner `fields`, per-item
     `actions`); show `emptyText` when empty.
   - `custom` → expose the `#custom-section` slot with the section object; the
     host renders whatever component it likes, switching on `section.component`.
   - `table` → `columns` + `rows`; render each cell by the column `type` (badge
     from `badge_colors`, `money` with the column `currency`, `image` as a
     thumbnail); when a column has `emitName`, make its cell tap emit that event
     with the row's raw value; show `emptyText` when no rows; render table
     `actions`. Columns in `sortableColumns` (or all of them, if omitted) get a
     clickable sort header: sort `rows` client-side, or — if `sort_url` is set —
     re-fetch it with `sort_column`/`sort_direction`.
4. Wire every `ShowAction`: `emitName` ⇒ emit + handle (confirm/call/refresh);
   else navigate/call `link` (with `method`). Re-fetch the show endpoint after any
   action that changed the record, and forward the open tab's hash when navigating.
5. Render every `icon` by the shape of its value — Lucide name, or `<img>` for a
   URL / `data:image` / same-origin path (§6.0); anything else renders nothing.

---

### 6.7 Backdrop (`background`)

A detail page takes the same optional `background` key a form does — a hex colour
or an image URL, with the identical accept/reject rules and the identical
"validate, never interpolate" requirement. See **§2.16** for the full table; it is
the same contract, and the frontend shares one implementation for both.

```jsonc
{
  "show": {
    "title": "Acme Corp",
    "icon": "https://cdn.example.com/acme-logo.png",   // §6.0
    "background": "#0b1220",                            // OMITTED when unset
    "tabs": [ … ]
  }
}
```

When a page carries one, render it as a padded, rounded panel rather than a bare
tint bleeding to the viewport edge.

---

### 6.8 Live refresh (`refreshInterval`)

`refreshInterval` (seconds) on a show page re-fetches the WHOLE page on that interval
while it is visible — the same rule as a dashboard's (§12.8): never faster than every
5 seconds, paused while the tab is hidden, an immediate re-fetch when it is shown
again, and no poll while an action's form modal is open.

```php
DynamicShow::make($post->title)
    ->refreshInterval($post->isPublishing() ? 10 : null);
```

Send it only while the record is still changing. Each re-fetch returns a new
descriptor, so the page that comes back WITHOUT it stops the polling — the server
decides when it is over.

The re-fetch is **silent**: the page stays on screen and the new descriptor replaces
it when it arrives — no spinner, no top progress bar (the library counts these
requests as quiet, `quietly()` in `utils/loadingBar`), and a re-fetch that fails keeps
the page shown until the next one. The re-fetch after a show action works the same way.

## 7. Tabbed forms — the `TabbedForm` shape

Some `…/form` endpoints return a **tabbed form** instead of a single
`DynamicForm`: a title and a set of **tabs**, where **each tab carries its own
independent `DynamicForm`** (its own `submitLink`, `formMethod` and `inputs`).
It's the editable counterpart of `DynamicShow` (§6) — same tab structure, but the
tab bodies are forms rather than read-only sections.

A tabbed form is returned under the same `data` key as a plain form, so detect
the shape: **`data.tabs` present ⇒ `TabbedForm`; otherwise it's a `DynamicForm`
(§2).**

Example — the doctor "edit patient" page (`GET /doctor/patients/:id/form`): a
**Public data** tab (PUT the patient) and a **Records** tab (POST a new treatment
record for that patient):

```jsonc
{
  "data": {
    "title": "Aziz Mel",
    "subtitle": "Edit patient",       // OMITTED when null
    "icon": "User",                   // Lucide icon name, OMITTED when null
    "saveAll": true,                  // show the batch "Save all" button — DEFAULT true
    "tabs": [
      {
        "key": "public",
        "label": "Public data",
        "icon": "IdCard",             // OMITTED when null
        "form": { /* a full DynamicForm — §2 (submitLink PUT …/patients/:id, inputs, …) */ }
      },
      {
        "key": "records",
        "label": "Treatment records",
        "icon": "FileText",
        "count": 3,                   // small count badge on the tab; OMITTED when null
        "form": { /* a full DynamicForm — §2 (submitLink POST …/records) */ }
      }
    ]
  }
}
```

> Same stripping rule as everywhere else — `subtitle`, `icon` and `count` are
> omitted when null. Each tab's `form` is a normal `DynamicForm`, so its own
> `cancelButtonTitle`/`actionButtonTitle` may still be `null` (§2).

### 7.1 FormTab

```jsonc
{
  "key": "records",                  // stable id
  "label": "Treatment records",
  "icon": "FileText",                // OMITTED when null
  "count": 3,                        // count badge on the tab header; OMITTED when null
  "form": { /* DynamicForm — §2 */ }
}
```

Each tab's `form` is a **complete, standalone `DynamicForm`**: render it exactly
as §2 (selects, containers, validation, …) and submit it on its own to its own
`submitLink`/`formMethod`, navigating to its own `redirectTo` on success. Tabs are
**independent** — submitting one does not touch the others.

### 7.1.1 Which tab opens

Same rule as a show page (§6.6): the **URL hash** picks the tab —
`…/patients/9/edit#records` opens `records`, and switching tabs rewrites the hash
(`replaceState`, so Back isn't flooded). This is what makes **Edit** from
`…/patients/9/show#records` land on the records tab of the form instead of tab #1.
An unknown key falls back to the first tab, so forwarding a hash is always safe.

### 7.1.2 `saveAll` — submitting every tab at once

Tabs are independent, but they're usually filled in one sitting, so the page also
offers one **"Save all"** button above the tab bar. `saveAll` on the `TabbedForm`
controls it: **default `true`**, send `false` to hide it (for a page whose tabs
must be saved deliberately one at a time). Only an explicit `false` hides it — a
missing key means "show it".

Behaviour of the button:

1. Submit the tabs **in order, one at a time** — tabs of a page often depend on
   each other, and a serial run reports progress in an order the user can follow.
2. Mark each tab on its header as it resolves: **✓** stored, **✗** failed.
3. Don't stop at a failure — carry on so the remaining tabs still get their turn.
4. If anything failed, **open the first failing tab** (its inline field errors are
   already rendered) and go no further.
5. Only when **every** tab is in, honour the redirect: the first tab that declares
   a `redirectTo` wins, prompting for a destination when that is a list (§2.15).
6. A **second click re-sends only what's still missing** — a tab already marked ✓
   is skipped, so a saved tab is never POSTed twice. A tab saved through its own
   submit button counts as ✓ too.

### 7.2 TypeScript types (tabbed form)

```ts
interface FormTab {
  key: string;
  label: string;
  icon?: string;        // Lucide name
  count?: number;       // tab-header badge
  form: DynamicForm;    // §2.5
}

interface TabbedForm {
  title: string;
  subtitle?: string;
  icon?: string;        // Lucide name
  background?: string;  // hex colour or image URL (§2.16)
  saveAll?: boolean;    // batch save button; absent ⇒ true (§7.1.2)
  tabs: FormTab[];
}
```

### 7.3 Rendering checklist (tabbed form)

1. Under `data`: if `tabs` is present render a `TabbedForm`, else a `DynamicForm` (§2).
2. Render `title`/`subtitle`/`icon` and the tab bar — each tab's `label`/`icon` and
   its `count` badge when present. Open the tab named in the URL hash, else the
   first (§7.1.1).
3. For the active tab, render `tab.form` as a normal form (§2 + the form checklist
   in §5): its own fields, submit, validation and `redirectTo`. Keep every tab's
   body **mounted** (hide it, don't destroy it) so unsaved input survives a tab
   switch — and so **Save all** can submit a tab the user never opened.
4. Unless `saveAll` is `false`, render the batch **Save all** button and follow
   §7.1.2 — serial submit, per-tab ✓/✗, retry only what's missing.

---

## 8. Trees — the `DynamicTree` shape

For hierarchies: categories, menus, org charts.

### 8.1 The rows stay FLAT

The backend does **not** send nested `children`. It sends the same flat row list the
`index` endpoint already sends — each row carrying a parent key — and the frontend
nests them. That means no recursive Resource, no eager-load ladder, no recursive CTE:
the existing endpoint, its Resource, its filters and its sorting all keep working. A
tree is a rendering choice, not a second data pipeline.

The trade is explicit: the **whole tree loads at once**, so serve it *unpaginated*.
Right for categories and menus; wrong for a hundred thousand nodes.

Two flat-list cases the renderer handles rather than trusting the payload, because
both happen with real data:

- **Orphans** — a row whose parent is not in the payload (filtered out, soft-deleted).
  Dropping it would silently lose data, so it is promoted to a root.
- **Cycles** — a row that is its own ancestor (bad data, or a botched move). It would
  hang a naive recursive walk, so anything unreachable from a root is promoted to a root.

### 8.2 Endpoints

```
GET  categories/tree-data  → { "tree_data": <DynamicTree> }   // the schema
GET  categories           → { "categories": { "data": [ …flat rows… ] } }   // unpaginated
POST categories/move      → 200                                // only if reorderable
```

### 8.3 `tree_data`

```jsonc
{
  "tree_data": {
    // Node columns — the SAME TableColumn shape as §3.1, rendered by the same
    // display_type dispatch. So a node can carry badges, links, booleans and an
    // actions column, exactly like a table row.
    "columns": [
      { "search_key": "name",   "display_key": "name", "display_type": "string", "show_in_table": true },
      { "search_key": "status", "display_type": "badge", "badge_colors": { … }, "show_in_table": true },
      { "display_key": "actions", "has_action": true }
    ],

    "idKey": "id",              // row key holding the node's own id
    "parentKey": "parent_id",   // row key holding the parent's id; null/absent ⇒ root
    "positionKey": "position",  // sibling order column (only when reorderable)

    "defaultExpandDepth": 1,    // 0 = all collapsed, -1 = expand everything
    "searchable": true,         // show the client-side search box
    "reorderable": true,        // allow drag to re-order and re-parent

    "reorderUrl": "/admin/categories/move",  // where a move is POSTed (see §8.4)

    "createUrl": "/categories/create",       // create link — see below
    "createButtonTitle": "Add category"      // optional label; defaults to "Create"
  }
}
```

#### `createUrl` — one key, two places

Which one you get is decided by whether the value is a **template**:

| Value | Where the button appears |
|-------|--------------------------|
| a plain URL — `/categories/create` | the **page header**, exactly as `table_data.createUrl` is for a table (§3.3.1) |
| an `:id` template — `/categories/create?parent=:id` | on **each node**, as a hover-revealed "add child", with every `:field` token substituted from that node's own row |

A template only means anything against a row, so the header button emits
`addButtonClicked` without navigating rather than landing on a literal `:id`; and a
plain URL gets no per-node button, or every node would sprout a duplicate of the page's
own Create. Token substitution is the same rule a `linkAddress` cell uses (§3.1).

The header button is rendered by `<DynamicPageComponent>` for a `tree` page, from this
same schema — a tree needs no `table_data` to get one.

### 8.4 Moving a node

With `reorderUrl` set, the tree POSTs the move **itself** — the same way the delete
modal owns its own `DELETE` — so drag-and-drop works with no extra host wiring:

```jsonc
POST /admin/categories/move
{ "id": 9, "parent_id": 3, "position": 1 }   // parent_id null ⇒ dropped at the root
```

`position` is the node's new **0-based index among its new siblings**. Without a
`reorderUrl` the tree emits a `move` event instead and the host persists it.

`SearchableModel::moveTreeNode()` applies exactly this payload: it re-parents the node
and rewrites its new siblings' positions inside a transaction.

**It also re-checks the cycle server-side.** The UI already refuses to drop a node into
its own subtree, but this endpoint is reachable without the UI — and a node made its own
ancestor detaches that entire branch from every root, so the subtree just vanishes from
the tree with no error raised anywhere. It returns `422` instead.

### 8.5 Search

Client-side, over every displayable column. A match keeps its **ancestor chain** (or a
deep hit would be unreachable) and its whole subtree; ancestors kept only as a path are
auto-expanded, since matching a leaf four levels down is useless if the branches stay shut.

### 8.6 Rendering checklist (tree)

1. `GET tree-data` → the schema. `GET index` **unpaginated** → the flat rows.
2. Nest the rows by `parentKey`; promote orphans and cycle members to roots.
3. Expand `defaultExpandDepth` levels.
4. Render each node's `show_in_table` columns by `display_type` (§3.1); the `has_action`
   column becomes the node's action buttons (`deleteButtonClicked` is handled for you).
   Columns get a HEADER ROW and share one `grid-template-columns` with every node, so a
   value stays under its header at any depth — indentation is padding inside the first
   cell, never a margin on the row (which would shear the other columns out of line).
   Rows are tinted progressively by depth, so nesting is readable without guide lines.
5. If `reorderable`, POST `{id, parent_id, position}` to `reorderUrl` on drop, then refetch.
6. `createUrl` → the page header's create button, or a per-node "add child" when it is an
   `:id` template (§8.3).

---

## 9. Sidebar (`DynamicSidebar`)

A schema-driven sidebar lets the backend define the app shell's navigation
without hard-coding routes in the frontend layout.

### 9.1 Envelope

The sidebar is returned once, **on the session request** — the profile /
`check-login-status` call the app already makes on boot (§9.6), alongside the user:

```jsonc
{ "user": { … }, "sidebar": <DynamicSidebar> }
```

### 9.2 `DynamicSidebar`

| Key         | Type              | Required | Description                                           |
|-------------|-------------------|----------|-------------------------------------------------------|
| `brandName` | `string`          | ✓        | Brand name shown beside the logo.                     |
| `home`      | `string`          | ✓        | Route the logo links to (e.g. `"/admin"`).            |
| `logo`      | `string`          |          | Path to the brand logo image.                         |
| `variant`   | `"panel"\|"account"` |       | Theme variant — `"panel"` (default) or `"account"`.   |
| `nav`       | `SidebarNavItem[]`| ✓        | The navigation tree.                                  |

### 9.3 `SidebarNavItem`

| Key        | Type               | Required | Description                                             |
|------------|--------------------|---------|---------------------------------------------------------|
| `to`       | `string`           | ✓       | Route path. Ignored on group items (those with children).|
| `label`    | `string`           | ✓       | i18n key or plain text.                                  |
| `icon`     | `string`           |         | Lucide icon name (`"Users"`, `"LayoutDashboard"`, …).    |
| `exact`    | `boolean`          |         | Use exact-active matching (for overview/home links).     |
| `badge`    | `number`           |         | Count badge. A group without its own badge shows the sum of its children's. |
| `children` | `SidebarNavItem[]` |         | Sub-items — turns this item into a collapsible group.    |

### 9.4 PHP usage

```php
use AriyaTech\DynamicUI\Models\Sidebar\DynamicSidebar;
use AriyaTech\DynamicUI\Models\Sidebar\SidebarItem;
use AriyaTech\DynamicUI\enums\LucideIcons;

return DynamicSidebar::make('Dental Clinic', '/admin')
    ->logo('/images/logo.png')
    ->variant('panel')
    ->item(SidebarItem::make('/admin/dashboard', 'Dashboard', LucideIcons::LayoutDashboard)->exact())
    ->item(
        SidebarItem::make('', 'Patients', LucideIcons::Users)->children(
            SidebarItem::make('/admin/patients', 'All Patients', LucideIcons::Users),
            SidebarItem::make('/admin/patients/create', 'New Patient', LucideIcons::UserPlus),
        )
    );
```

### 9.5 Frontend rendering

Pass the `nav` array to `<DuiSidebar>`. Icon strings are resolved to Lucide
components automatically — both string names (from JSON) and imported component
references (from a host layout) work:

```vue
<DuiSidebar
  :variant="sidebar.variant ?? 'panel'"
  :nav="sidebar.nav"
  :home="sidebar.home"
  :brand-name="sidebar.brandName"
  :logo="sidebar.logo"
  :user="currentUser"
  collapse-cookie="sidebar-collapsed" />
```

> **Use the package's `<DuiSidebar>` and `<AppSplash>` — do not write your own.**
> See §9.7. A hand-rolled shell drifts from the schema and from the theme, and it is
> the one part of the app every screen sits inside.

### 9.6 Where the sidebar comes from: the session request

**Ship the sidebar on the request that establishes the session** — the profile /
`check-login-status` call the app already makes on boot — not from a separate
`/sidebar` fetch.

```jsonc
GET /api/profile          // or /api/check-login-status — whatever your app calls it
{
  "user":    { "id": 9, "name": "Dr. Sara", "email": "…", "avatar": "/storage/…" },
  "sidebar": { "brandName": "Dental Clinic", "home": "/admin", "variant": "panel", "nav": [ … ] }
}
```

Why it belongs there, and not on its own endpoint:

- **The nav IS the permission set.** Which sections a user may reach is decided by the
  same check that decided they are logged in at all. Splitting them means two requests
  that can disagree — and the window where they do is a sidebar advertising a section
  the API will refuse.
- **One round trip before first paint.** The shell cannot render until it knows both the
  user and the nav. Two requests means two waterfalls, and a sidebar that pops in after
  the page it frames.
- **Re-auth refreshes the nav for free.** Role changes, a new branch, a feature flag —
  anything that changes what the user may see changes it on the next session check,
  with no cache to invalidate.
- **Logged out is one answer, not two.** A `401` (or a `{ "user": null }`) takes the nav
  with it, so there is no path where a stale sidebar outlives the session.

Return `badge` counts on the nav items in the same payload (unread notifications,
pending orders) and the shell renders them without a third request; a group with no
badge of its own sums its children's (§9.3).

**What does NOT belong here: the platform's branding** — name, icon, favicon, colours.
That has its own public endpoint (§11), for the mirror image of the reasons above: the
login screen must be branded *before* a session exists, and branding is per-tenant where
this payload is per-user. Putting it here would make it uncacheable and unavailable to
exactly the screen that needs it first.

**Frontend wiring.** `GET /api/profile`, fixed — unlike `pageResolveUrl` and
`platformUrl` this is NOT runtime config. It is one route on the app's own API rather
than a per-deploy address, and the layer had a knob for it that no host ever turned.
Read the payload with `IDynamicSessionResponse`, and fetch it through the injected
`http` adapter (`useDynamicUi()`) rather than a bare `$fetch`, so the host's auth
headers and refresh-on-401 apply. `app/layouts/dynamic-panel.vue` is the worked
example: one `useAsyncData` call, both halves fed to `<DuiSidebar>`, and it degrades to
a built-in nav when the endpoint is absent so the layout still renders as an install
check. A host that answers the session elsewhere overrides that layout — a host
`app/layouts/dynamic-panel.vue` resolves ahead of the layer's.

On the PHP side, build the nav in a **Service** gated by the same abilities the API
uses — `EXAMPLES.md` §8.8 is the worked example — so the nav cannot advertise a section
a policy will refuse.

#### Preloading sidebar pages

A link can carry its page descriptor, so clicking it needs no `dynamic-page` request (§10):

```php
return $sidebar->preloadPages(app(AdminPageResolver::class), request(), except: ['/']);
```

```jsonc
{ "to": "/products", "label": "Products", "page": { "type": "table", "schemaUrl": "…", "dataUrl": "…" } }
```

- **Only a pointer is sent:** a descriptor with `schemaUrl` and no inline `schema`. It says
  where the schema and rows live, so it can't go stale. An inline schema can hold live
  values (dashboard stats, a settings form), so those links keep resolving per click.
- **List expensive pages in `except`.** Each handler runs on every session request, and
  one whose page would be discarded anyway, like a dashboard, only wastes its queries.
- **The schema and rows are still requested per page.** Only the `dynamic-page` call goes.
- **The request has no `path` or `domain`.** A resolver that answers differently per
  domain should not preload.

`<DuiSidebar>` registers these, and the layer's catch-all route uses one only for a bare URL
in the language the nav arrived in. Anything else asks the API as before: a URL with a query
string, a language switch, a reload, or a link with no `page`.

### 9.7 The host shell: `<AppSplash>` + `<DuiSidebar>`

Both ship with the package. **Use them rather than writing the equivalent**, in every
Nuxt app that extends this layer.

```vue
<!-- app.vue — the splash covers hydration, then is removed. -->
<script setup lang="ts">
import { AppSplash } from "@ariyatech/dynamic-ui";
const booting = ref(true);
onMounted(() => { booting.value = false; });
</script>

<template>
  <AppSplash
    v-if="booting"
    tone="panel"
    app-name="Dental Clinic"
    logo="/images/logo.png"
    credit="Made by ariya-tech.net" />
  <NuxtLayout v-else>
    <NuxtPage />
  </NuxtLayout>
</template>
```

| Component | Why the package's |
|---|---|
| `<AppSplash>` | Rendered **once at the root** while the app hydrates. The saved locale is restored *before* first paint by the layer's `i18n-init` plugin, so this is a pure boot screen with no locale swap to hide. Its colours come from the `--dui-*` hooks and its `tone` (`"panel"` light admin / `"gold"` portal), so a rebrand flows through; and it honours `config.forceAriyaLogo`, which is what keeps a preview/staging deploy visibly distinct from production. A hand-written splash has none of that. |
| `<DuiSidebar>` | The whole app shell: mobile drawer, desktop icon rail, collapse state persisted per portal, profile popup, group badges that sum their children, and the `#header-actions` / `#footer-controls` / `#profile-menu` slots. It consumes `nav` in exactly the shape §9.2 defines, so a backend nav change needs no frontend edit. |

`<DuiSidebar>` is auto-imported by the layer; `AppSplash` is imported from the package
root. `app/layouts/dynamic-panel.vue` is a working example — copy it into your own
`app/layouts/` and edit the nav + user blocks (a host layout of the same name shadows
the layer's).

---

## 10. Dynamic pages (`DynamicPage`)

Everything above describes one *part* of a screen. This section answers the
question before that: **"what is this URL?"**

Normally the frontend owns that answer — a `pages/products/index.vue` that knows to
fetch `table_data`, a `pages/products/[id].vue` that knows to fetch a `show`. But
the schema already describes the whole screen; the only thing those files add is
*which* endpoint to call, and that is something the backend already knows.

So a dynamic page inverts it. The frontend ships **one catch-all route**. Any URL no
page file claims is sent to the backend, and whatever comes back is what renders.
Adding a screen becomes a backend-only change — no new page file, no SPA redeploy.

### 10.1 The request

```
GET {resolveUrl}?path=/products/42&domain=admin.acme.com&locale=ar&…
```

| Param    | Meaning                                                                 |
|----------|-------------------------------------------------------------------------|
| `path`   | The SPA path, **locale prefix already stripped** — `/products/42`, never `/ar/products/42`. Always starts with `/`. |
| `domain` | The host the **user** is on (`admin.acme.com`, `shop.acme.com:3000`).    |
| `locale` | Active frontend locale, when the app has i18n configured.                |
| …        | The page's own query string is forwarded, so a resolver can read `?tab=`, `?status=`, … |

> **Why `domain` is sent explicitly.** The backend cannot infer it. The `Host` header
> it receives belongs to the call the *frontend* made — the API's own domain — and
> under SSR that call comes from the Nuxt server, not the browser. So one app serving
> `admin.acme.com` and `shop.acme.com` has no other way to tell which one a path was
> requested from. Read it with `$request->query('domain')`; combine it with `path` to
> resolve the same path to different pages per domain.

`resolveUrl` is `dynamic-ui.pages.route` in Laravel (default `/api/dynamic-page`) and
`NUXT_PUBLIC_DYNAMIC_UI_PAGE_RESOLVE_URL` in Nuxt. **They must match.** The Nuxt side
has **no default** since 1.18.0: left unset, the catch-all makes no request and renders
every unmatched URL as a plain 404 — so set it explicitly wherever dynamic pages are on.

> The resolver can describe any page in the app, so put it behind the same auth
> middleware as the pages it describes (`dynamic-ui.pages.middleware`).

### 10.2 The response

```jsonc
{
  "page": {
    "type": "table",          // form | tabbed_form | show | table | cards | tree | dashboard | html
    "title": "Products",      // optional — see below
    "description": "Everything in the catalogue",   // optional sub-heading
    "icon": "Package",        // optional; a Lucide name OR an image URL (§6.0 rules)
    "background": "#0f172a",  // optional backdrop (§2.16 rules)
    "layout": "admin",        // optional; which frontend layout wraps the page

    "schema": { /* the §2 / §3 / §6 / §7 / §8 / §12 payload for this type */ },

    "dataUrl": "https://api…/admin/products",       // table | cards | tree only
    "dataKey": "products",                           // optional; response key holding the rows
    "schemaUrl": "https://api…/admin/products/table-data",  // instead of inline `schema`

    "html": "<h1>…</h1>",     // html only
    "meta": { }               // optional; extra server data, ignored by the renderers
  }
}
```

**`schema` is not a new dialect.** It is byte-for-byte the payload that type already
has:

| `type`        | `schema` is…                                    | Also needs  |
|---------------|-------------------------------------------------|-------------|
| `form`        | the `DynamicForm` from `data` (§2)              |             |
| `tabbed_form` | the `TabbedForm` from `data` (§7)               |             |
| `show`        | the `DynamicShow` from `show` (§6)              |             |
| `table`       | the `DynamicTable` from `table_data` (§3)       | `dataUrl`   |
| `cards`       | the same `DynamicTable`, opened as cards (§3.4) | `dataUrl`   |
| `tree`        | the `DynamicTree` from `tree_data` (§8)         | `dataUrl`   |
| `dashboard`   | the `DynamicDashboard` (§12)                    |             |
| `html`        | — (send `html` instead)                          |             |

That is what keeps **one** renderer for both entry points: a resource behaves
identically whether the host routed to it explicitly or the server resolved it.

**`title` is optional, and ignored where the schema carries its own.** A `show`, a
`form`, a `tabbed_form` and a `dashboard` already render a heading out of their schema
— sending a page title too would draw a second, blank header above it. Send it for
`table`, `cards`, `tree` and `html`, which have no heading of their own.

**`layout` is the server's call, and has to be.** The frontend registers ONE route
for every dynamic page, so a layout fixed there would wrap an admin table and a
customer-facing detail page in the same shell. This side is the only one that knows
which a given URL is — the same knowledge that picks the page type at all. Send
whatever the frontend calls its layout (`"admin"`, `"customer"`); omit it and the
route's own fallback layout applies.

**A rows page names its two endpoints — the same two it already has.** A resource
has `index-data` (`indexTableData`) for the columns and `index` for the rows, and
both belong to the backend, so the descriptor carries both:

| Key         | Is                                        | Required                       |
|-------------|-------------------------------------------|--------------------------------|
| `dataUrl`   | the `index` endpoint — where the ROWS come from, answering the §4 filter request | always |
| `dataKey`   | the response key the rows sit under (`"products"` for `{"products": {"data": […]}}`) | optional — the frontend finds the paginated collection on its own |
| `schema`    | the `table_data`/`tree_data` payload, INLINE | one of these two |
| `schemaUrl` | the `index-data` endpoint, for the frontend to fetch instead | one of these two |

`dataUrl` is a separate key because a `table_data` schema has never carried one: a
hand-written page supplied it by knowing its own resource, and a resolved page
cannot.

**`schema` or `schemaUrl` — pick per resource.** Inline `schema` costs one round
trip instead of two, and lets the schema depend on the request (a per-tenant column
set, a role-filtered action list). `schemaUrl` lets a resolver hand over the URL it
already has without building a table it may not need, and keeps the resolve response
small. Send both and `schema` wins, so don't — it reads like two sources of truth.

> A `tree` must serve `dataUrl` **unpaginated** (§8.1) — the frontend nests the whole
> flat list client-side, so a paginated endpoint silently truncates the hierarchy.

### 10.3 Saying "no page here"

Two forms, both accepted:

```
404  { "page": null, "message": "Page not found." }      ← preferred
200  { "page": null }
```

**A failed request is not a missing page.** A 500, a timeout or a malformed body is
an *error*; the frontend keeps the two apart and must, or a backend outage would
look like every URL in the app having been deleted. An unrecognised `type` is also
treated as "no page" — a newer backend sending a type an older frontend doesn't know
is an ordinary deployment state, and a 404 is a much better answer to it than a
blank shell.

**A failed resolve is reported with the status the backend gave it.** Any status in
`400`–`599` reaches `<DynamicErrorPage>` unchanged — `401`, `403`, `419`, `422`,
`429`, `503`; only a request that produced no usable status at all (DNS, TLS, CORS, a
timeout) becomes a `502`. This matters because the resolver sits behind the same auth middleware as the
pages it describes: an expired session answers `401`, and **the "sign in" button
`<DynamicErrorPage>` renders for it is what gets someone back to signing in**, exactly
as it is for the session request (§9.6). Collapsing that into "the API is unreachable"
showed "Bad Gateway" to a user who had simply been logged out.

**Rendered in place, not as a fatal error.** The Nuxt layer's `DynamicPageRoute.vue`
renders `<DynamicErrorPage>` directly rather than calling `showError({ fatal: true })` —
a fatal error unmounts the WHOLE app and mounts only the host's `error.vue`, which is
right for "the app itself broke" and far too heavy for "this one URL has nothing behind
it" (a stale link, a bot probing `/wp-admin`), the overwhelmingly common case. Rendering
inline keeps the route's own layout — sidebar, header, every other open tab's client
state — mounted exactly as it was; only this route's content changes. The HTTP status is
still set faithfully (`setResponseStatus`), so a crawler, an uptime check or a cache layer
still sees the real code. A host building its own catch-all (§10.6) should do the same:
render its error state in place rather than raising a fatal error for an ordinary 404.

### 10.4 Rendering checklist (dynamic page)

1. Register a catch-all route **last**, so every real page outranks it.
2. `GET {resolveUrl}?path=…`. No page ⇒ render the error state IN PLACE (the Nuxt
   layer's `<DynamicErrorPage>`, §13) and still set the real HTTP status on the
   response (Nuxt: `setResponseStatus`) — not a fatal error, which would tear down
   the whole app for what is usually just one missing URL.
3. Dispatch on `type` and hand `schema` to the renderer that type already has.
4. `table`/`cards`/`tree`: seed sort/paging from the schema (§3), fetch `dataUrl`
   with the §4 payload, and re-fetch on every sort/filter/page change.
5. `html`: **sanitize before rendering.** The markup arrives as JSON a client can put
   anything into, so it gets the same treatment as a `background` or an `icon` —
   validate, never interpolate. The Nuxt layer's `sanitizeHtml()` drops scripts,
   event handlers, `style` attributes and `javascript:` URLs against an allowlist.

### 10.5 PHP usage

```php
use AriyaTech\DynamicUI\Models\Page\DynamicPage;
use AriyaTech\DynamicUI\enums\LucideIcons;

class ProductPages
{
    // GET /products — schema inline (one round trip; can vary per request)
    public function index(Request $request): DynamicPage
    {
        return DynamicPage::table(
                Product::table(),
                route('api.products.index'),   // index      → the ROWS
                'products',                     // the key they sit under
            )
            ->title(trans('product::product.products'))
            ->icon(LucideIcons::Package)
            // Which shell it renders in. `$request->query('domain')` is the user's
            // host, so one app can answer the same path differently per domain.
            ->layout($request->query('domain') === config('app.admin_domain') ? 'admin' : 'customer');
    }

    // The same page, handing over the two endpoints instead of building the table.
    public function indexByUrl(Request $request): DynamicPage
    {
        return DynamicPage::tableFrom(
                route('api.products.tableData'),  // index-data → the COLUMNS
                route('api.products.index'),      // index      → the ROWS
                'products',
            )
            ->title(trans('product::product.products'))
            ->layout('admin');
    }

    // GET /products/{id} — a detail page carries its own title, so none is set here.
    public function show(string $id, Request $request): ?DynamicPage
    {
        $product = Product::find($id);

        // null ⇒ the frontend 404s. Do NOT return an empty page for a missing record.
        return $product ? DynamicPage::show($product->show()) : null;
    }

    // GET /products/{id}/edit
    public function edit(string $id, Request $request): ?DynamicPage
    {
        $product = Product::find($id);

        return $product ? DynamicPage::form($product->form()) : null;
    }
}
```

Register the patterns in `config/dynamic-ui.php`. They match in **declaration
order, first hit wins**, and `{placeholder}` matches a single path segment — so
concrete paths go above placeholder ones, or `products/{id}` captures the literal
`"create"` out of `products/create`:

```php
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

A handler receives the matched placeholders, then the request — `show($id, $request)`
— and returns a `DynamicPage`, or `null` to fall through to the next pattern.

Apps whose routes live in the database (a CMS, a per-tenant menu) bind their own
resolver instead and ignore the config map entirely:

```php
// A host binding registered first wins — the provider binds the default with bindIf.
$this->app->bind(PageResolver::class, DatabasePageResolver::class);
```

### 10.6 Frontend rendering

The Nuxt layer ships the catch-all route; it is **off by default**, because turning
it on changes what the app does with every 404.

```ts
// nuxt.config.ts — file-based routing
export default defineNuxtConfig({
  extends: ['@ariyatech/dynamic-ui/nuxt'],
  dynamicUi: {
    // `layout` is only the FALLBACK, for pages that don't send one of their own.
    dynamicPage: { enabled: true, layout: 'dynamic-panel' },
  },
})
```

An app that builds its own route table never sees that registration — `routes()`
receives the scanned list and returns a replacement — so it appends the route
itself:

```ts
// app/router.options.ts
import type { RouterConfig } from '@nuxt/schema'
import { dynamicPageRoute } from '#dynamic-ui-app/dynamic-page/route'

export default <RouterConfig>{
  routes: (_routes) => [
    ..._routes,
    dynamicPageRoute({
      layout: 'dynamic-panel',   // LAST; fallback only — the payload's own `layout` wins
      home: '/dashboard',        // where the inline error screen's "go home" goes (default '/')
      loginPath: '/login',       // where its "sign in" goes on a 401/419 (default '/login')
    }),
  ],
}
```

The page applies the payload's `layout` with Nuxt's `setPageLayout()` on every
resolve — including client-side navigations — so moving from an admin table to a
customer detail page switches shells.

Either way, nothing else is needed — the route resolves, renders and 404s on its
own **in place** (§10.3 — no fatal error, no lost layout). A host that needs a
`#custom` slot or its own handling of an `emitName` row action writes a thin page
around the component instead, rendering its own not-found state the same way:

```vue
<script setup lang="ts">
import { DynamicErrorPage, DynamicPageComponent, useDynamicPage } from '@ariyatech/dynamic-ui'

const route = useRoute()
const { page, state, resolvePage, reload } = useDynamicPage()
await resolvePage('/api/dynamic-page', route.path)
</script>

<template>
  <DynamicPageComponent
    v-if="page"
    :page="page"
    :reload="reload"
    @dynamic-emit="onAction">
    <template #custom="{ field }">…</template>
  </DynamicPageComponent>
  <DynamicErrorPage v-else :status="state.notFound ? 404 : (state.status ?? 502)" @action="onAction" />
</template>
```
---

## 11. Platform branding (`DynamicPlatform`)

The platform's identity and brand — **name, icon, favicon and colours** — from one
**public** endpoint.

### 11.1 Why this is not on the session request

Branding deliberately does *not* ride the session payload (§9.6), and the two reasons
are the whole design:

- **The login screen has to be branded before a session exists.** Anything gated behind
  authentication cannot theme the page a user authenticates on.
- **Branding is per-TENANT; the session is per-USER.** That makes this response
  cacheable — CDN, shared, long-lived — in a way session data never is.

So: unauthenticated, cacheable, and safe to call before anything else.

### 11.2 The request

```
GET {platformUrl}        // NUXT_PUBLIC_DYNAMIC_UI_PLATFORM_URL — no default; unset ⇒ never requested
```

```jsonc
{
  "platform": {
    "name":    "Acme Clinic",
    "icon":    "/storage/brand/logo.png",       // app logo — splash mark + sidebar brand
    "iconDark":    "/storage/brand/logo-d.png", // optional; dark mode only — see 11.9
    "favicon": "/storage/brand/favicon.png",    // browser tab
    "faviconDark": "/storage/brand/fav-d.png",  // optional

    "theme": {
      "primary":      "#f04888",
      "primaryLight": "#f472a6",
      "primaryDark":  "#be2864",

      // ONLY to diverge from the light brand — see 11.4.
      "dark": { "primary": "#ff6aa4", "primaryLight": "#ffa0c4", "primaryDark": "#d64a80" }
    },

    // The component LOOK — inputs, buttons, tables. Optional; see 11.11.
    "uiTheme": "material",

    // How a visitor reaches the platform — footers, help pages. Optional; see 11.12.
    "contactEmail": "hello@acme.test",
    "contactPhone": "+1 555 0100",
    "contactAddress": "1 Main St, Springfield",
    "contactHours": "Mon–Fri, 9:00 – 17:00"
  }
}
```

A bare object (no `platform` wrapper) is accepted too, so a host can serve this straight
from an existing settings endpoint without re-wrapping it.

**Every key is optional, and "send nothing" is a valid answer.** The frontend falls back
on every count: the `--dui-*` hooks resolve to a built-in palette when undefined, and the
splash and sidebar already take a name and logo as props.

**Expect it once per app start, and from the browser as well as the server.** Under SSR
the server fetches it so the first paint is already branded, and the result travels in
the page payload — but that payload is part of the rendered HTML, so a CDN, an `swr`/
`isr` route rule, a prerendered route or the back-forward cache can serve a second
visitor a brand that was current when the page was *rendered*. The client therefore
re-requests at every app start and repaints if anything moved. It does not block boot,
a failure keeps whatever is already on screen, and a tenant who changes their logo sees
it on the next open rather than whenever a cache they cannot see expires. Cache the
response as aggressively as you like — that is what §11.1 makes it safe for; just do
not expect exactly one request per visitor.

### 11.3 Absent is not empty

This is the one thing to get right.

The frontend emits a CSS declaration **only** for a shade that arrived and validated.
That is not tidiness — `--dui-primary: ;` is *not* the same as leaving the hook
undefined. An empty custom property makes `var()` substitute empty, the declaration
becomes invalid at computed-value time, and the colour resolves to `unset` instead of
falling back.

So **omit the key**; do not send `""` or `null` and expect a fallback.

### 11.4 How a colour becomes CSS

`assets/css/_theme.css` never *sets* a `--dui-*` hook — every rule only *reads* one
(`var(--dui-primary, 149 112 36)`). A hook defined anywhere therefore wins
unconditionally, at any specificity, in any order, and an undefined one falls through.

Each hex maps onto the **two representations** the stylesheet needs:

| Sent | Becomes | Why |
|------|---------|-----|
| `primary` | `--dui-primary` (RGB channels, `240 72 136`) | Tailwind writes `rgb(var(--c-primary) / <alpha>)`, so `bg-primary/10` needs channels. A hex there produces no colour at all. |
| `primary` | `--dui-svg-primary`, `--dui-color-primary` (hex) | inline SVG fills and the loading bar want a colour, not channels |
| `primaryLight` | `--dui-primary-light` + `--dui-color-primary-light` | |
| `primaryDark` | `--dui-primary-dark` | the stylesheet reads no hex twin for this one |
| `secondary` | `--dui-secondary` + `--dui-color-secondary` | the accent; `bg-secondary` and inline SVG both want it |
| `dark.*` | the same hooks, `--dui-dark-*` prefixed | |

**A light brand alone themes both modes.** Each `.dark` rule chains
`--dui-dark-primary` → `--dui-primary` → the default tier → the built-in fallback, so
send `dark` only where dark mode should genuinely differ.

Since 1.10.0 there are **three tiers**, not two, and knowing which is which is what
makes branding predictable:

| Tier | Hooks | Set by |
|---|---|---|
| brand | `--dui-*` / `--dui-dark-*` | this payload, or the host's own CSS |
| default | `--dui-default-*` / `--dui-default-dark-*` | the package's default panel theme (11.8) |
| built-in | the literal in `var(…, x)` | `assets/css/_theme.css` |

Full precedence per mode:

```
dark:   --dui-dark-*  →  --dui-*  →  --dui-default-dark-*  →  --dui-default-*  →  built-in
light:  --dui-*       →  --dui-default-*  →  built-in
```

The dark chain deliberately puts an explicit **light** brand above the default tier's
**dark** shade: a host that set one brand colour meant it for both modes, and a package
default must not override a stated choice just because it happens to have a dark variant.

Colours are **validated, not trusted** — `#rgb` or `#rrggbb` only. Anything else
(`red`, `#ff`, a `javascript:` URL, an attempted `}` escape) is dropped, and drops to the
fallback rather than emitting a broken rule. `icon` and `favicon` go through the same
`src` rule as a schema `icon` (§6.0): absolute `http(s)`, a `data:image/…`, or a
**root-relative** path — a protocol-relative `//host/x.png` is rejected.

### 11.5 Name and icon vs the sidebar

`sidebar.brandName` and `sidebar.logo` (§9.2) already exist and stay **authoritative
where present**. One app can serve an admin panel and a customer portal that
legitimately carry different names and logos, and that is a per-portal decision the
sidebar payload owns.

The order is: **sidebar → platform → the host's own prop.**

### 11.6 PHP usage

```php
use AriyaTech\DynamicUI\Models\Platform\DynamicPlatform;
use AriyaTech\DynamicUI\Models\Platform\DynamicTheme;

return DynamicPlatform::make(config('app.name'))
    ->icon($settings->logo_url)
    ->favicon($settings->favicon_url)
    ->theme(
        DynamicTheme::make($settings->brand_color)      // #f04888
            ->light($settings->brand_color_light)
            ->deep($settings->brand_color_dark)
    );
```

`deep()` is the darker SHADE; `dark()` is the dark MODE. An unset shade is omitted from
the payload, per 11.3.

### 11.7 Frontend rendering

Handled by the layer — `plugins/dynamic-platform.ts` fetches `platformUrl` once, caches
it in `useState` (so SSR's copy transfers to the client), and applies it through
`useHead`:

- `<style id="dui-theme">` — the default tier's declarations, then the payload's
- `<link rel="icon">` **and** `<link rel="apple-touch-icon">` — the mode's favicon
- `<meta name="theme-color">` — derived from the mode's `primary`, so the browser
  chrome and an installed PWA's splash match the panel instead of disagreeing with it
- a title template, `"<page> · <name>"`

It is a **head injection, not `documentElement.style.setProperty` on mount**. Setting
the properties after hydration paints the fallback palette first and repaints branded a
tick later — a visible flash of the wrong brand on every cold load, which is the thing
this feature exists to prevent.

It **fails open**: a missing endpoint, a 500 or a malformed colour leaves the CSS
fallbacks and the host's own props exactly as they were.

For a host driving this itself, `themeCss(theme, tier?)` and `themeCssVars(theme, tier?)`
are exported from the package and do the validation and the hex→channels conversion.
`platformIcon()`, `platformFavicon()` and `platformThemeColor()` resolve the light/dark
variants, and `usePlatform()` is the composable a host reads the resolved brand from:

```ts
const { name, icon, favicon, theme, themeColor, contactEmail, contactPhone } = usePlatform()
```

It **reads** the plugin's state and never re-requests — a component that fetched on its
own would race the plugin, and a page with both a sidebar and a splash would do it twice.

### 11.8 Theme presets and the default panel theme

The package ships **ten** complete presets. Each sets all **four** theme colours —
primary, its light and deep shades, and the secondary accent — in **both** modes. That
is the point: picking "Light Blue" should finish the job, not leave an operator to
choose three more hexes that go with it.

| Slug | Label | Primary |
|---|---|---|
| `panel` | Indigo Panel | `#4f46e5` |
| `light-blue` | Light Blue | `#0284c7` |
| `blue` | Deep Ocean | `#2563eb` |
| `emerald` | Forest Green | `#059669` |
| `teal` | Mint | `#0d9488` |
| `amber` | Sunset | `#b45309` |
| `crimson` | Crimson | `#dc2626` |
| `rose` | Rose | `#e11d48` |
| `violet` | Plum | `#7c3aed` |
| `slate` | Graphite | `#475569` |

**The slug is stored, the label is shown.** They are separate so a display name can
change without migrating a settings column — `emerald` reads as "Forest Green" today and
every tenant that picked it keeps working if that wording changes.

The dark half is what separates a preset from a tenant who picked one colour: a mid-tone
brand chosen to read on white panels is usually too dark to read on a near-black one, and
the stylesheet can chain a light brand into dark mode but cannot lighten it.

```php
DynamicTheme::preset('light-blue');             // all four colours, both modes
DynamicTheme::preset('emerald')->deep('#046');  // …adjusted
DynamicTheme::presetOptions();                  // ['light-blue' => 'Light Blue', …]
DynamicTheme::presetSwatch('crimson');          // label + the four light hexes
```

`presetOptions()` is what a settings picker renders. On the frontend the same list is
`themePresetOptions()`, which additionally carries each preset's four hexes as a
`swatch` so a select can show the palette rather than only its name.

An unknown name returns an **empty** theme rather than throwing — a preset name normally
arrives from a settings row, and a typo there must not 500 the public branding endpoint.

`panel` is the **default panel theme**. When a platform response carries no colours at
all, the frontend paints it into the `--dui-default-*` tier, so a tenant who has never
opened a branding screen still gets a coherent panel in both modes instead of the
library's legacy gold.

It is a separate **tier** precisely so it cannot outrank anyone: a host's own `brand.css`
and a tenant's payload both win over it (see the chain in 11.4). Change it with
`NUXT_PUBLIC_DYNAMIC_UI_DEFAULT_THEME=emerald`, or set it to `""` to paint no default
tier and keep the legacy palette.

The preset hexes are duplicated in both halves (`DynamicTheme::PRESETS` and
`core/utils/themePresets.ts`) on purpose: a backend that offers a picker needs them to
draw the swatches. **They must be changed in both.**

### 11.9 Light and dark logos

`iconDark` and `faviconDark` are optional, and only worth sending when the light asset
genuinely fails in dark mode — which it routinely does. A wordmark exported as dark ink
on transparent is invisible on a near-black sidebar, and the usual workaround (baking a
white plate behind it) puts a bright rectangle in the quietest corner of the panel.

They are **fields rather than something derived** because a colour can be chained from
light to dark by the stylesheet and a raster logo cannot.

The frontend swaps them with the **app's** colour scheme, not the operating system's:
that is the one it can observe, and a light OS running the panel in dark mode is the
common case this exists for. Both go through the same `src` rule as every other icon
(11.4): absolute `http(s)`, a `data:image/…`, or a root-relative path.

Absent ⇒ the light asset is used in both modes.

### 11.10 Where the brand reaches

`<DuiSidebar>` reads the platform itself when its `brand-name` / `logo` props are empty,
so the order in 11.5 holds with no host wiring:

```
sidebar.brandName / sidebar.logo   →   platform.name / platform.icon   →   the host's prop
```

A host that needs the same brand somewhere the sidebar is not — a splash screen, a
printable header — reads `usePlatform()` (11.7).

### 11.11 The UI theme (`uiTheme`)

`theme` picks the **colours**; `uiTheme` picks the **shape** — what an input, a button,
a table and the pager look like. The two are independent: every UI theme paints from the
same brand channels, so any look works in any palette, and changing one never asks an
operator to revisit the other.

| `uiTheme` | Look |
|---|---|
| `vibrant` *(default)* | Glassy surfaces, gradient accents, bold focus rings — the look of every release before 1.20.0 |
| `soft` | Clean SaaS: large radii, soft shadows, hairline borders |
| `minimal` | Flat and dense: hairlines, no shadows, small radii, tight rows |
| `material` | Material Design 3: filled text fields with a **floating label**, pill buttons, data-table rows |
| `laravel` | Breeze / Jetstream: gray-300 inputs, uppercase tracking-widest buttons, gray-50 table header, Laravel's segmented paginator |
| `shadcn` | shadcn/ui: zinc neutrals, hairline borders, a soft 3px focus ring, sentence-case headers, an outlined active page |
| `fluent` | Microsoft Fluent 2: 4px controls, inputs with a darker bottom stroke and a brand underline on focus, high-contrast focus ring, DataGrid header |

**Server-only.** There is no env var or build option for it: the look is a per-tenant
decision an admin makes at runtime (the ui-settings screen, PHP `README.md` Part 7), and
a second source would only raise the question of which one wins.

**Absent or unknown ⇒ `vibrant`.** Both halves validate: PHP's
`DynamicPlatform::uiTheme()` drops a slug it does not ship, and the frontend's
`uiThemeName()` resolves anything else to the default rather than passing it through —
an unknown name would match no theme file and leave every control unstyled.

**How it is applied.** The layer writes `data-dui-ui="<name>"` onto `<html>` in the same
reactive head as the colours — during SSR, so the first paint already has the right
controls, and again after a `refresh: "platform"` (§15), so a save on the settings screen
repaints without a reload. All seven themes ship in one stylesheet, each scoped under
`:where([data-dui-ui="<name>"])`; `:where()` keeps the scope at zero specificity, so a
utility a component adds on top still wins exactly as it did before themes were
switchable. `vibrant` also matches when the attribute is absent, which keeps a plain Vue
app (no Nuxt plugin) on the old look.

```php
DynamicPlatform::make('Acme')
    ->theme(DynamicTheme::preset('emerald'))
    ->uiTheme('material');               // one of DynamicPlatform::UI_THEMES
```

```ts
const { uiTheme } = usePlatform()        // "material" — always a known name
```

The list lives twice — `UI_THEMES` in the layer's `core/utils/uiThemes.ts` and
`DynamicPlatform::UI_THEMES` in PHP (the settings picker needs it) — and the two must be
kept in step, like the colour presets in 11.8.

### 11.12 Contact details (`contactEmail`, `contactPhone`, `contactAddress`, `contactHours`)

The platform's public email, phone, address and support hours, as plain display strings — what a storefront
footer, a help page or a login screen's "contact us" shows. They ride on this payload
rather than a host endpoint of its own for the same reason the name does: per-tenant,
needed before a session exists, and edited on the same ui-settings screen (the
`contact_email` / `contact_phone` / `contact_address` / `contact_hours` settings,
General tab). An app-store listing's support URL usually points at such a help page,
so the details must come from the tenant's settings rather than a build-time default.

Blank ⇒ absent (11.3): the frontend's own fallback applies instead of an empty
`mailto:`. Read them with `usePlatform().contactEmail` / `.contactPhone` /
`.contactAddress` / `.contactHours` (11.7). The address and hours are from 1.26.0.

```php
DynamicPlatform::make('Acme')
    ->contactEmail($settings->email)
    ->contactPhone($settings->phone)
    ->contactAddress($settings->address)
    ->contactHours($settings->hours);
```

### 11.13 A host's own settings on the ui-settings screen

From 1.29.0 a host puts settings it keeps in its OWN store on the package's
ui-settings screen, instead of building a second settings screen. They then sit
behind the screen's middleware, its `ability` and the `ALLOW_EDIT_PLATFORM_SETTING`
switch, like the package's own fields — switching the screen off hides them too.

```php
// a service provider's boot()
PlatformSettingsSchema::extend(new AcademySettingsExtension());
```

`PlatformSettingsExtension` has four methods:

| Method | Returns |
|---|---|
| `tabs()` | `[{group, label?, icon?, fields}]`. A `group` that is one of the package's (`general`, `theme`, `branding`, `dashboard`, `encryption`) is **merged**: the fields follow the package's in that tab and one Save sends both. Any other group is a new tab after the package's. |
| `rules()` | Laravel rules for the host's keys, dots escaped (`settings.home\.title`). **One for every key**: a key with no rule is dropped from the validated data and never reaches `save()`, while the request still answers 200. The package's own rule wins if a key is declared twice. |
| `save($settings, $files)` | Stores the host's part of the validated submission and returns the keys written. It receives the whole maps and picks its own; the package never stores a key outside its schema. |
| `isBrand($key)` | True when the key feeds the §11 brand (through `PlatformBrand::extend()`), so the save answers `refresh: "platform"` (§15). |

Field names follow the screen's convention: `settings[key]` for a value, `files[key]`
for an upload. Every tab posts to the package's endpoint
(`PUT {api_prefix}/ui-settings`).

**Frontend:** nothing new. The screen is still a §7 tabbed form, and a host's fields
are ordinary §2 inputs (an orderable list, a rich-text editor, a colour) that the form
renderer already draws.

## 12. Dashboards (`DynamicDashboard`)

The one screen every panel has, and the one screen every panel used to hand-write. A
dashboard is not a table, a form or a detail page, so until 1.10.0 it fell outside this
contract entirely: each host built its own page, its own chart components and its own
response shape, and none of it was reusable by the next app.

A `DynamicDashboard` is the same kind of object as the rest — the backend describes it,
one frontend component renders it, and **adding a chart is a backend change**.

Every chart is drawn with plain SVG and CSS. There is **no charting dependency**, which
is why the chart list below is closed: a backend can only ask for a shape the panel can
actually draw, rather than naming one and having the widget silently disappear.

### 12.0 The envelope

Served either as a §10 dynamic page:

```php
DynamicPage::dashboard($dashboard)->layout('admin');
```

```jsonc
{ "page": { "type": "dashboard", "layout": "admin", "schema": { /* §12.1 */ } } }
```

…or straight from a host-routed endpoint as `{ "dashboard": { … } }`.

A dashboard carries its own title, greeting and icon, so a `dashboard` page **ignores**
the page-level `title`/`description`/`icon` rather than drawing a second header over the
dashboard's own — the same rule `form` and `show` follow.

```jsonc
{
  "title":       "Overview",
  "description": "Everything at a glance",
  "greeting":    "Welcome back, Sara",
  "icon":        "LayoutDashboard",
  "refreshInterval": 30,          // seconds; omit or 0 for no polling
  "dataUrl":     null,            // see 12.8
  "stats":   [ /* 12.1 */ ],
  "widgets": [ /* 12.2 */ ]
}
```

`stats` and `widgets` are **always present**, even when empty — a dashboard still being
built should render its own empty state, not look like a response the frontend failed to
parse.

### 12.1 Stat cards (`stats`)

The KPI tiles across the top. Four per row on desktop, two on tablet, one on mobile.

```jsonc
{
  "key":        "appointments_today",   // stable; the v-for key
  "label":      "Appointments today",
  "value":      42,
  "icon":       "CalendarClock",        // Lucide name or an image URL (§6.0)
  "color":      "blue",                 // a BadgeColor name; omit for the brand
  "trend":      12.5,                   // SIGNED % vs the previous period
  "trendLabel": "vs last month",
  "sparkline":  [4, 6, 5, 9, 8, 12, 14],
  "link":       "/appointments",        // makes the whole tile a link
  "prefix":     "$",
  "suffix":     ""
}
```

```php
StatCard::make('appointments_today', trans('dashboard.today'), $today)
    ->icon(LucideIcons::CalendarClock)
    ->color(BadgeColor::Blue)
    ->trend(12.5, trans('dashboard.vs_last_month'))
    ->sparkline([4, 6, 5, 9, 8, 12, 14])
    ->link('/appointments');
```

Three things are easy to get wrong here:

- **`value` may be a number or a string, and the difference matters.** A number is
  localised by the frontend, which knows the viewer's locale. A **string** is printed
  verbatim — that is how you ship a currency total already formatted in the tenant's
  own convention, or `"1.2k"`. Sending a string turns the frontend's formatting off for
  that card, which is the point; `prefix`/`suffix` are for when you want it **on** and
  decorated.
- **`trend` is signed.** The arrow and the red/green come from the sign, so `-3` and `3`
  are two different cards. Do not send an absolute value with a separate direction flag —
  that is a second source of truth that can contradict the number beside it.
- **`color` is optional, and omitting it is better than guessing.** No colour means the
  tile uses the **brand**, so a dashboard whose backend says nothing about colour still
  looks like the product it is part of.

### 12.2 Widgets (`widgets`)

Everything below the tiles, on a **12-column** grid (6 on tablet, 1 on mobile). Every
widget shares this frame:

```jsonc
{
  "type":      "chart",        // chart | list | table | html | calendar
  "title":     "Revenue",
  "subtitle":  "Last 12 months",
  "icon":      "TrendingUp",
  "width":     "two_thirds",   // see below; absent ⇒ "full"
  "link":      "/finance",     // a "view all" in the header
  "linkLabel": "View all",
  "meta":      {}
}
```

`width` is normally a **fraction**: `quarter` · `third` · `half` · `two_thirds` ·
`three_quarters` · `full`. The grid is 12 columns on desktop, 6 on tablet and 1 on
mobile, and a fraction is the one description that survives all three.

It may also be an **integer 1–12**, an explicit column count for the splits six
fractions cannot express — a 5/7 row, or three 4s under a 12:

```php
ChartWidget::area($months)->title('Revenue')->span(5);   // "width": 5
ChartWidget::donut()->title('By status')->span(7);
```

The renderer derives the tablet span by halving and rounding up (a 5 becomes 3, a 1
stays 1), which is exactly the reinterpretation the fractions avoid — so prefer a
fraction unless the count genuinely is what you mean.

Out of range is **clamped** to 1–12 rather than rejected, because the failure is silent
at the other end: the frontend maps a count to a literal Tailwind class, and a `0` or a
`13` has no class, so the widget would fall back to full width and quietly break the row
it was meant to share.

> The helper is `span()`, not `columns()` — `TableWidget::columns()` is the table's
> column list, and one name meaning two things across five widgets and a sixth is the
> kind of overload only ever found by a fatal.

An **unknown `type` renders nothing at all** — no card, no placeholder. A newer backend
is a normal deployment state, and an empty frame saying "there is something here you
cannot see" is worse than the grid reflowing. (An unknown *chart kind* does show a
message; see 12.3.)

### 12.3 `chart`

Two payload shapes, picked by the kind.

**Cartesian** — `line` · `area` · `bar` · `stacked_bar` · `horizontal_bar`. Shared x
`labels`, one `data` array per series, positional against them.

```jsonc
{
  "type": "chart", "chart": "area", "title": "Revenue", "width": "two_thirds",
  "labels": ["Jan", "Feb", "Mar"],
  "series": [
    { "name": "2026", "data": [1200, 1840, 1610], "color": "#f04888" },
    { "name": "2025", "data": [900, 1500, 1720], "dashed": true }
  ],
  "valuePrefix": "$", "height": 240, "showLegend": true, "showGrid": true
}
```

**Slices** — `donut` · `pie` · `radial`. Each slice carries its own label and has no x
position.

```jsonc
{
  "type": "chart", "chart": "donut", "title": "By status", "width": "third",
  "slices": [
    { "label": "Confirmed", "value": 128, "color": "#22c55e", "link": "/appointments?status=confirmed" },
    { "label": "Pending",   "value": 31,  "color": "#f59e0b" }
  ],
  "centerLabel": "Appointments"
}
```

```php
ChartWidget::area(['Jan', 'Feb', 'Mar'])
    ->title(trans('dashboard.revenue'))
    ->series(ChartSeries::make('2026', [1200, 1840, 1610])->color('#f04888'))
    ->valuePrefix('$')
    ->twoThirds();

ChartWidget::donut()
    ->title(trans('dashboard.by_status'))
    ->slices(
        ChartSlice::make(trans('status.confirmed'), 128)->color('#22c55e'),
        ChartSlice::make(trans('status.pending'), 31)->color('#f59e0b'),
    )
    ->centerLabel(trans('navigation.appointments'))
    ->third();

// The single-series shorthand — it dispatches on the chart type, so the same
// call fills `series` for a bar and `slices` for a pie.
ChartWidget::bar()->points(['Cleaning' => 42, 'Whitening' => 31]);
```

Rules worth knowing:

- **Only the half the chart reads is emitted.** A donut carrying `"series": []` would
  read to anyone debugging as "the backend forgot the data", when the slices are right
  there. PHP enforces this; hand-built JSON should too.
- **`null` in `data` is a GAP, not a zero.** The line breaks across it rather than
  interpolating through, because a line drawn straight through a missing month invents
  data. A series with any gap also gets **no area fill** — closing the shape across a
  gap fills under data that does not exist.
- **A series shorter than `labels` is padded with nulls; a longer one is truncated.**
  Both are silent: a short series is the normal state of a current-month bucket.
- **Send raw counts to a slice chart.** Percentages are computed from the total of the
  slices sent; pre-normalising to 100 double-counts. A **zero-value slice is kept** — it
  draws no wedge but holds its legend row, which is how "0 cancelled" stays visible
  instead of looking like a status the backend forgot.
- **Colours are optional and validated** (`#rgb` / `#rrggbb` only, per §11.4). An absent
  or invalid one falls to the shared palette, whose first two entries are the brand — so
  a single-series chart is branded with nothing sent.
- **The y-axis baseline is pinned to 0** unless the data goes negative. Scaling to the
  data's own minimum is what makes 1000→1010 look like a tenfold climb.
- An **unknown `chart`** renders "not supported by this version" inside the card. Unlike
  an unknown widget type, the card is visibly there and missing its contents, which
  needs explaining.

### 12.4 `list`

A ranked list with a bar per row — a leaderboard.

```jsonc
{
  "type": "list", "title": "Top doctors", "width": "third",
  "items": [
    { "label": "Dr. Sara Ahmed", "value": 42, "color": "#3b82f6",
      "description": "Orthodontics", "link": "/doctors/1", "icon": "/storage/avatars/1.jpg" },
    { "label": "Dr. Omar Khalil", "value": 31, "display": "31 visits" }
  ],
  "max": null
}
```

Bars are measured **against the largest value**, which makes the list about relative
standing. `max` switches to a fixed ceiling, which makes it about progress toward a
target. They look the same and mean different things, so the widget says which.

`value` is what the bar measures; `display` is what gets printed when the two differ —
that is how a revenue row shows `"$1,240"` while still being drawn against the other
rows' raw numbers.

### 12.5 `table`

A static table — today's appointments, the latest orders.

```jsonc
{ "type": "table", "title": "Upcoming", "width": "two_thirds",
  "section": { /* a §6.2 ShowTableSection, verbatim */ } }
```

**Not a new table dialect.** The payload under `section` is byte-for-byte the one a show
page's table tab sends, and the frontend renders it with the very same component — so
badge columns, money columns, image cells, row tints, actions columns and remote sorting
all work here on day one, and cannot drift from how they behave on a show page.

```php
TableWidget::make()
    ->title(trans('dashboard.upcoming'))
    ->columns([
        ShowColumn::make('patient', trans('dashboard.patient')),
        ShowColumn::make('when', trans('dashboard.when'), ShowFieldType::DateTime),
        ShowColumn::badge('status', trans('common.status'), ['confirmed' => BadgeColor::Green]),
    ])
    ->rows($upcoming)
    ->link('/appointments', trans('common.view_all'))
    ->twoThirds();
```

The section's own `title`/`icon` are never set — the widget frame already draws a header,
and filling both renders the heading twice.

For a table that **filters and pages**, this is the wrong widget: that is a `table`
dynamic page (§10), and a dashboard should link to it.

### 12.6 `html`

```jsonc
{ "type": "html", "title": "Notice", "width": "half",
  "html": "<p>Clinic closed on <strong>Friday</strong>.</p>" }
```

**Sanitized** against the same allowlist as an `html` dynamic page (§10) before it
reaches `v-html` — scripts, event handlers, `style` attributes and `javascript:` URLs do
not survive. Do not ship anything that depends on them; it will silently not appear.

### 12.7 `calendar`

A week grid of **resources** against **days** — who is available when, and what is booked
against them.

```jsonc
{
  "type": "calendar", "title": "This week",
  "days": ["2026-06-20", "2026-06-21", "2026-06-22"],
  "resources": [
    { "id": 1, "name": "Dr. Sara Ahmed", "color": "#3b82f6", "hint": "Orthodontics" }
  ],
  "availability": [
    { "resourceId": 1, "dayOfWeek": 6, "startTime": "09:00", "endTime": "15:00" }
  ],
  "events": [
    { "resourceId": 1, "date": "2026-06-20", "startTime": "10:30", "endTime": "11:00",
      "title": "Mona N.", "description": "Cleaning", "status": "confirmed",
      "statusColor": "green", "link": "/appointments/91/show" }
  ]
}
```

Generic on purpose. It started as a doctor-schedule grid, but nothing here is clinical: a
resource is any bookable thing (a room, a vehicle, a staff member) and an event is
anything with a day and a time.

**Two different axes carry the two payloads, and mixing them up is the easy mistake.**
Availability **repeats weekly** and is matched to a column by `dayOfWeek` (`0` = Sunday …
`6` = Saturday — the numbering PHP's `date("w")` and JavaScript's `Date#getDay()` both
use). An event is a **one-off** matched by its `date`, and an event whose date is not one
of `days` is simply not rendered rather than pushed into a column it does not belong to.

All four keys are emitted even when empty: an absent one is indistinguishable from a
backend that forgot to send it, which is the difference between "no one is on this week"
and a bug.

Keep each resource's `color` **stable across requests** — a colour that changes between
two polls makes the same doctor look like a different one.

Overlapping events **cascade downward**, each keeping full column width, rather than
splitting the column. At this width half a column fits about four characters, so both
entries would become unreadable; pushed down, the second is still legible and still
obviously at that hour.

### 12.8 Live data (`refreshInterval`)

`refreshInterval` is in **seconds**. The frontend re-requests on that interval, **pauses
while the tab is hidden**, and fires once immediately when the tab regains focus — so a
dashboard left open overnight costs nothing and is current the second it is looked at
again, instead of showing yesterday until the next tick.

Send it for anything an operator watches; leave it off for a report, where a figure that
moves under the reader is a nuisance.

A §10 dashboard re-resolves **the whole page**: the figures *are* the descriptor, so
there is nothing else to ask for, and the title, the stat set and the widget list can all
legitimately change between polls. `dataUrl` exists only for a host-routed dashboard whose
data lives at its own endpoint.

The frontend clamps the interval to a floor of 5 seconds — not because anyone would send
`1` deliberately, but because a misread unit (milliseconds in a seconds field) becomes a
request storm that is very hard to attribute from the server side.

### 12.9 Rendering checklist (dashboard)

1. `stats` → tiles, 4 / 2 / 1 per row. `value` string ⇒ print verbatim; number ⇒ localise.
2. `widgets` → a 12-column grid; map `width` to a span with **literal** classes.
3. `chart` → dispatch on `chart`; cartesian reads `labels` + `series`, slices read `slices`.
4. `null` in a series breaks the line and suppresses the area fill.
5. `table` → hand `section` to the §6.2 table renderer unchanged.
6. `html` → sanitize before `v-html`.
7. `calendar` → availability by `dayOfWeek`, events by `date`; overlaps cascade down.
8. `refreshInterval` → poll, pause when hidden, refresh on focus.
9. Unknown widget type ⇒ render nothing. Unknown chart kind ⇒ render a message.

### 12.10 Frontend rendering

`<DynamicDashboardComponent :dashboard="schema" :reload="reload" />`. A §10 `dashboard`
page is wired for you by `DynamicPageComponent`, including `reload`.

The pieces are exported individually for a host laying out its own dashboard:
`DashboardStatCard`, `DashboardWidgetCard`, `DashboardWidgetComponent`, `DashboardList`,
`DashboardCalendar`, `DashboardChart`, `DashboardLineChart`, `DashboardBarChart`,
`DashboardArcChart` — plus the chart maths (`plotPoints`, `smoothPath`, `areaPath`,
`arcSlices`, `valueBounds`, `alignSeries`, `colorAt`, `CHART_PALETTE`).

---

### 12.11 Server status (`<DuiServerStatus>`)

A card with the API host's **CPU**, **memory**, **disk**, load and uptime, refreshed
every few seconds. Turned on and off **on the backend only**: the ui-settings screen's
*Dashboard* tab has one switch, `dashboard.server_status` (off by default).

While it is on, the brand payload (§11) carries where to read it:

```jsonc
"serverStatus": { "url": "https://api.example.com/api/admin/ui-settings/server-status", "interval": 10 }
```

and that endpoint (behind the ui-settings screen's own admin middleware) answers:

```jsonc
{
  "enabled": true,
  "status": {
    "hostname": "web-1", "os": "Linux 6.8.0", "php": "8.3.12", "uptime": 864000,
    "cpu":    { "percent": 12.5, "cores": 4, "load": [0.42, 0.51, 0.48] },
    "memory": { "total": 8589934592, "used": 3221225472, "available": 5368709120, "percent": 37.5,
                "swap_total": 2147483648, "swap_used": 0 },
    "disk":   { "path": "/var/www/api", "total": 107374182400, "used": 42949672960, "free": 64424509440, "percent": 40 },
    "taken_at": "2026-11-14T10:00:00+00:00"
  }
}
```

Switched off, the key is absent from the brand and the endpoint answers
`{ "enabled": false }`.

- Memory "used" is `MemTotal − MemAvailable`, the kernel's own figure — "free" alone
  counts the page cache as used. CPU is measured over a quarter second between two
  `/proc/stat` reads. Disk is the volume holding the Laravel app.
- A reading the server cannot take (not Linux, `/proc` hidden) is `null`, never `0`.
  The card shows "—" for it rather than an empty meter that looks like an idle machine.
- **Frontend:** place `<DuiServerStatus />` on the dashboard once. It reads
  `serverStatus` from the platform state, renders **nothing** while it is absent, polls
  at `interval` seconds (minimum 3), pauses while the browser tab is hidden, and stops
  if the endpoint starts answering `enabled: false`, or `401`/`403` (an admin the
  screen's `ability` denies sees no card, not an error). Labels are built in (en/ar/ku,
  `server.*`). Meters turn amber at 70 % and red at 90 %.
- Poll interval: `dynamic-ui.platform_settings.server_status_interval`
  (`DYNAMIC_UI_SERVER_STATUS_INTERVAL`, default 10).

## 13. The error page (`DynamicErrorPage`)

Every app in this family was writing its own 404, and every one wrote it slightly
differently: different copy, a hard-coded brand colour, and usually no distinction
between the four statuses that need four different things from the reader.

`<DynamicErrorPage>` is that screen, themed off the `--dui-*` hooks like everything else,
with its copy going through `t()` so a host translates it by defining keys rather than by
forking the component.

```vue
<DynamicErrorPage
  :status="error.statusCode"
  @action="onAction" />
```

| Prop | |
|---|---|
| `status` | the HTTP status; anything unrecognised is treated as a generic failure |
| `title` / `message` | override the built-in copy for this status |
| `home` | where "go home" points |
| `allowRetry` | hide the retry button on a 5xx the host knows is fatal |
| `details` | a stack or a request id, in a collapsed block — **only** when the host passes one |

It emits one event: `action` with `"home"`, `"retry"` or `"login"`.

### 13.1 What it deliberately does not do

**It does not redirect, clear a cookie, or know where the host's login lives.** A 401
renders a "sign in" button and emits `login`; the host decides what that means, because
only the host knows which of its portals the browser is on and which cookie holds that
portal's token. That is the same split §10 draws for a failed resolve: the package
reports the status faithfully, the host acts on it.

**It takes no layout.** A fatal error can come *from* the layout — a malformed sidebar
payload is the classic one — and an error page that re-mounts the thing that just threw
renders a blank screen instead of the message. It is a full-height standalone surface; a
host that wants chrome around it wraps it itself.

### 13.2 The five cases

| Status | Case | Primary action |
|---|---|---|
| 404, 410 | not found | go home |
| 403 | forbidden | go home |
| 401, 419 | unauthenticated | **sign in** |
| 502, 503, 504 | service unavailable | go home + retry |
| anything else ≥ 500 | server error | go home + retry |

**403 is not grouped with 401**, and that is the distinction most hand-written error
pages miss: on a 401 the caller is unknown and a login form is the answer, while on a 403
the caller is known and merely lacks a permission — so sending them to a login form they
are already past just loops them through it.

Retry is offered only on a 5xx. The same 4xx request will fail the same way.

### 13.3 Copy keys

All optional — each falls back to the built-in English below. Since 1.19 the keys are
`ui.error_page.*` (they were `ui.error.*`, which collides with the `ui.error` toast string
every host already defines, so vue-i18n could never resolve them); the old `ui.error.*`
key is still read as a second choice.

| Key | Default |
|---|---|
| `ui.error_page.not_found_title` | Page not found |
| `ui.error_page.not_found_message` | The page you are looking for does not exist, or it has been moved. |
| `ui.error_page.forbidden_title` | You do not have access |
| `ui.error_page.forbidden_message` | Your account does not have permission to view this page… |
| `ui.error_page.session_expired_title` | Your session has expired |
| `ui.error_page.session_expired_message` | Please sign in again to continue. |
| `ui.error_page.offline_title` | Service unavailable |
| `ui.error_page.offline_message` | We could not reach the server. This is usually temporary… |
| `ui.error_page.generic_title` | Something went wrong |
| `ui.error_page.generic_message` | An unexpected error occurred… |
| `ui.error_page.go_home` | Go to the home page |
| `ui.error_page.retry` | Try again |
| `ui.error_page.sign_in` | Sign in |
| `ui.error_page.details` | Technical details |

---

## 15. Telling the frontend to re-fetch (`refresh`)

Some mutations change things that live **outside** the screen that made them. An admin
saving the theme has just changed the brand every page paints with; one toggling a module
has changed the sidebar. The response that says "saved" is the only moment the frontend
can know — and without a flag the user keeps seeing the old logo until they happen to
reload, which reads as the save not having worked.

So any response may carry a `refresh` key:

```jsonc
{ "message": "Saved", "refresh": "platform" }
{ "message": "Saved", "refresh": ["platform", "session"] }
```

| Target | The frontend | Cost |
|---|---|---|
| `platform` | re-requests §11 and repaints in place | one cheap public request |
| `session` | re-fetches the user + sidebar (§9.6) | one request; the page survives |
| `app` | full reload | everything in memory, including unsaved input |

**Prefer the narrowest one that works.** `app` throws away every store, every open modal
and any unsaved text on the page — it is right for a locale or panel-mode change and
wrong as a way of avoiding working out what actually moved.

### 15.1 PHP usage

```php
use AriyaTech\DynamicUI\Concerns\RefreshesApp;
use AriyaTech\DynamicUI\enums\AppRefresh;

class SettingController extends Controller
{
    use RefreshesApp;

    public function update(UpdateSettingsRequest $request)
    {
        $settings = $request->input('settings', []);
        $this->repository->update($settings, $request->file('files', []) ?? []);

        // Conditional: saving the Security tab has no reason to re-fetch the brand.
        $brandChanged = (bool) array_filter(
            array_keys($settings),
            fn ($key) => str_starts_with($key, 'theme.') || str_starts_with($key, 'branding.'),
        );

        return $this->jsonResponse($this->withRefresh(
            ['message' => __('Saved')],
            ...($brandChanged ? [AppRefresh::Platform] : []),
        ));
    }
}
```

Passing no targets returns the payload untouched, so a caller can compute them
conditionally without branching around the call. Duplicates collapse; one target emits a
string and several emit a list.

Go through the enum rather than writing the key by hand. The frontend **validates the
value against a known list and ignores anything else** — correct for a payload a client
controls, and a terrible way to discover that someone typed `"Platform"`.

### 15.2 Frontend rendering

Handled by the layer. `plugins/dynamic-ui.ts` wraps the HTTP adapter, so **every** request
the library makes passes through one place regardless of which adapter the host supplied,
and that is where the flag is honoured — not in each caller.

Targets are applied narrowest-first with `app` **last**: a full reload discards everything
in flight, including the other refreshes if they were still running.

Two things worth knowing:

- **It runs inside `nuxtApp.runWithContext()`.** This fires after an `await` on the
  request, so no component instance is current and no Nuxt context is on the stack — the
  `useNuxtApp()` that `useState` reaches for would throw `[nuxt] instance unavailable`, on
  exactly the successful save the feature exists for.
- **`session` is announced, not performed.** The session lives in the host's own auth
  store, which the layer cannot reach, so it dispatches a `dui:refresh-session` window
  event for the host to listen for. Doing nothing silently would make the flag look
  supported when it is not.

A host driving this itself reads the flag with `refreshTargets(response)` /
`wantsRefresh(response, "platform")`, and re-fetches the brand with
`usePlatform().refresh()`.

Requests the **host** makes directly — its own stores, its own `$fetch` — do not pass
through the layer's adapter and are not inspected. Call the helpers there yourself.

---

## 16. Support tickets and voice input

A complete ticket system, shipped by the package end to end: storage, endpoints,
the agent inbox table, and the frontend's list / create form / thread. Everything
on a ticket is **polymorphic** — the owner who raised it (a customer, a driver, a
plain `User`, a vendor), the agent it is assigned to, the author of every message
and the record it is about (an order) — so one setup serves every portal a host
runs.

### 16.1 Portals

The backend mounts one route group per entry of `dynamic-ui.tickets.portals`
(`DYNAMIC_UI_TICKETS_ENABLED=true`). A portal has a **role**:

| role    | sees                         | can                                                     |
|---------|------------------------------|---------------------------------------------------------|
| `owner` | only tickets its user raised | open, reply (reopens a resolved/closed one), close      |
| `agent` | every ticket                 | reply, internal notes, triage, assign, inline-edit, delete |

Who the user is comes from the portal's **guard**, never from the request — a
portal is a route property (`ResolveTicketPortal:<key>`), so a customer's token
cannot ask the agent endpoints for anything. An owner asking for another owner's
ticket gets the same 404 as for one that does not exist.

```php
'portals' => [
    'customer' => ['role' => 'owner', 'guard' => 'customers-api', 'prefix' => 'customer/tickets'],
    'admin'    => [
        'role' => 'agent', 'guard' => 'admins-api', 'prefix' => 'admin/tickets',
        'as' => 'admin.tickets',            // route names your permission system gates
        'ticket_link' => '/tickets/:id',    // frontend path of a thread (table links)
        'owner_links' => ['customer' => '/customers/:id/show'],
    ],
],
```

### 16.2 Endpoints

| method | path (under the portal prefix) | role  | body / query |
|--------|--------------------------------|-------|--------------|
| GET    | `meta`                         | both  | — |
| GET    | `/`                            | owner | `?status=active\|open\|in_progress\|resolved\|closed&page=` |
| GET    | `/`                            | agent | the §4 table filter request |
| GET    | `table-data`                   | agent | — (§3 `table_data`) |
| POST   | `/`                            | owner | `{subject, body, category?, priority?, related_type?, related_id?, voice?}` |
| GET    | `{ticket}`                     | both  | — |
| POST   | `{ticket}/reply`               | both  | `{body, internal?, voice?}` — `internal` is agent-only; an owner sending it gets 422 |
| POST   | `{ticket}/close`               | owner | — |
| POST   | `{ticket}/update`              | agent | `{status?, priority?, category?, assignee?}` — `assignee`: `"me"`, `null`, or another agent's key |
| POST   | `inline`                       | agent | `{id, column: status\|priority, value}` |
| DELETE | `{ticket}`                     | agent | — |
| POST   | `transcribe`                   | both  | multipart `{audio, language}` → `{text, language}` (§16.6) |

`category` / `priority` are validated against the CONFIGURED lists; statuses are
the fixed workflow `open → in_progress → resolved | closed`.

### 16.3 `meta`

```json
{ "meta": {
  "portal": { "key": "customer", "role": "owner" },
  "statuses":   [{ "value": "open", "label": "Open", "color": { "background_color": "#DBEAFE", "text_color": "#1E40AF" } }],
  "priorities": [ … same shape … ],
  "categories": [ … same shape … ],
  "defaults": { "priority": "normal", "category": "general" },
  "limits":   { "subject": 150, "body": 5000 },
  "related":  [{ "type": "order", "label": "Order" }],
  "voice": { "enabled": true, "languages": { "en": "en-US", "ar": "ar-IQ", "ku": "ckb-IQ" },
             "serverLanguages": ["ku"], "transcribeUrl": "https://api…/customer/tickets/transcribe", "maxSeconds": 55 }
} }
```

Colours travel with the options so the frontend keeps no status → colour table of
its own. `transcribeUrl` is `null` when no server speech driver is configured.

### 16.4 The ticket

```json
{ "ticket": {
  "id": "uuid", "reference": "T-7F3A2C", "subject": "…",
  "category": "payment", "category_label": "Payment",
  "priority": "high", "priority_label": "High",
  "status": "in_progress", "status_label": "In progress", "is_closed": false,
  "awaiting": "owner",
  "owner":   { "kind": "customer", "role": "customer", "kind_label": "Customer", "id": 7, "name": "Sara", "avatar": null, "url": null },
  "related": { "type": "order", "id": "42", "label": "OT-1042", "url": "/orders/42" },
  "messages": [{
    "id": "uuid", "side": "owner|agent|system", "body": "…", "is_internal": false, "is_mine": true,
    "sender": { "kind": "customer", "name": "Sara", … },
    "event": null,
    "voice": { "language": "ku", "engine": "server" },
    "created_at": "…"
  }],
  "permissions": { "can_reply": true, "can_close": true, "can_update": false, "can_delete": false, "can_internal": false },
  "assignee": { …participant…, "is_me": true },
  "portal": "customer",
  "last_message_at": "…", "closed_at": null, "created_at": "…"
} }
```

- **Audience is decided by the server.** An owner portal never receives internal
  notes — not in `messages`, not as `latest_message`, not in `messages_count` — and
  never receives `assignee` / `portal`. `permissions` says which controls to draw;
  the frontend never asks "am I an admin?".
- `is_mine` is computed against the signed-in user, so bubbles align correctly
  even when agents and owners are the same model.
- A `system` message records a status change: `event: {type: "status", from, to,
  from_label, to_label}`; render it from `event`, in the viewer's language.
- `owner.role` is the pre-package alias of `owner.kind`, kept for clients already
  in the field.

### 16.5 Related records

`related_type` / `related_id` link a ticket to what it is about, through the
`TicketRelatedResolver` contract. The default reads `dynamic-ui.tickets.related`;
its `owned_by` map (owner kind → foreign key) is what stops an owner linking a
record that is not theirs. Not found and not yours are the same 422.
`related_aliases` (`['order_id' => 'order']`) maps a legacy request field onto the
same pair, for clients built before it existed — it goes through the same check.

### 16.6 Voice input

Dictation in **Arabic, English and Kurdish (Sorani)**, into ticket messages and any
form field marked `->voice()` (§2: `voice: true` or `voice: {languages: ["ar","ku"]}`).

The frontend picks an engine **per language**:

- **browser** — the Web Speech API, for languages the browser dictates (English,
  Arabic on Chromium). Words appear as they are spoken; no audio is uploaded by us.
- **server** — for codes in `serverLanguages` (Kurdish by default) and for every
  language on a browser without `SpeechRecognition`: the audio is recorded and
  POSTed to `transcribeUrl` as multipart `{audio, language}`; the answer is
  `{text, language}`. Errors are `502 {message}` — the provider's own error text
  is logged, never returned.

The backend driver is `dynamic-ui.voice.driver`: `google` (Speech-to-Text V2,
`chirp_2` — the model Google lists `ckb-IQ` under) or `openai` (any
OpenAI-compatible `/audio/transcriptions`). Without one, server languages are
listed as **unavailable** before the user speaks, rather than failing after.

The user picks the language they SPEAK, independently of the UI language; the
choice is remembered per browser. Ticket screens take `transcribeUrl` from their
portal's `meta`; ordinary forms need `NUXT_PUBLIC_DYNAMIC_UI_VOICE_TRANSCRIBE_URL`
pointing at `dynamic-ui.voice.route`.

### 16.7 Frontend components

```vue
<!-- owner portals -->
<TicketList api="customer/tickets" link="/tickets/:id" create-link="/tickets/new" />
<TicketCreateForm api="customer/tickets" :related="{ type: 'order', id }" link="/tickets/:id" />
<!-- either side -->
<TicketThread api="admin/tickets" :ticket-id="id" back-link="/tickets" />
```

`api` is the portal's base path, sent through the host's HTTP adapter (which
carries that portal's token). The **agent inbox** is not a component: it is a §10
dynamic page — the backend resolves `dynamic-ui.tickets.page.path` to a §3 table
with inline-editable status and priority.

`TicketCreateForm`'s "Describe your problem by voice" records once and fills the
whole form: the message gets the full text, the subject its first sentence.

### 16.8 Service levels (SLA) and satisfaction (CSAT)

Both opt-in: `dynamic-ui.tickets.sla.enabled` / `dynamic-ui.tickets.csat.enabled`.

**SLA.** Each priority carries two targets in hours (`tickets.sla.targets`): the team's
first public reply, and the resolution. Deadlines are set when the ticket opens, follow
a re-prioritisation until the first reply, and a reopened ticket owes a fresh
resolution window. Agent portals receive:

```json
"sla": { "state": "on_track|due_soon|breached|met", "state_label": "…",
         "color": { "background_color": "#…", "text_color": "#…" },
         "first_response_due_at": "…", "resolution_due_at": "…",
         "first_responded_at": "…", "resolved_at": "…" }
```

Owner portals never receive `sla` — only `reply_expected_by` (the first-reply deadline, while unanswered). The inbox table gains an `SLA` badge column; rows carry `sla` (state) and `sla_label`.
`dynamic-ui:tickets-sla` (scheduled every 15 minutes) fires `TicketSlaBreached`
(`kind`: `response` | `resolution`) once per breach — the host alerts its agents.

**CSAT.** On the FIRST resolution `TicketRatingRequested` fires (the host asks the owner
however it reaches them). Both sides receive
`"csat": {rating, comment, rated_at, can_rate}`; the owner rates with
`POST {prefix}/{ticket}/rating {rating: 1–5, comment?}` — only on a resolved/closed
ticket (422 otherwise; 404 while CSAT is off). `TicketRated` fires on each rating.

### 16.9 Importing a host's legacy tickets

`php artisan dynamic-ui:tickets-import [--dry-run] [--drop]` copies a host's own
`tickets` / `ticket_messages` (the schema the ariya-tech apps grew before the package
shipped one) into the package tables, keeping ids. Configure `tickets.legacy`:
`agent_model` (its messages are the agent side), `assignee_column`, and `related`
(legacy FK column → model). SLA / CSAT columns are copied when present. Re-runnable;
`--drop` removes the legacy tables only after verifying every row arrived.

---

## 17. Payload encryption (optional)

AES-256-GCM on the requests and JSON responses between the layer and the API. **Off
unless a key is set**; with no key nothing changes, and the backend does not even add
the middleware.

```
# Generate a pair
php artisan dynamic-ui:encryption-keys

# Laravel: secret, and never given to the frontend
DYNAMIC_UI_ENCRYPTION_PRIVATE_KEY=<private>

# Nuxt: public
NUXT_PUBLIC_DYNAMIC_UI_ENCRYPTION_PUBLIC_KEY=<public>
```

Each client generates a temporary ECDH P-256 pair per page load and sends its public half
in `X-Dui-Key`. Both sides run ECDH, then HKDF-SHA256 (no salt) twice, for one AES key per
direction: info `dynamic-ui request v1` and `dynamic-ui response v1`. A captured response
therefore cannot be sent back as a request. There is no IV setting: a random 12-byte IV is generated
per message and sent with it. It is not secret, but it must never repeat under one key.

**What this protects:** someone who captures the traffic cannot read it, even after
reading the app's JavaScript, because that holds only the public key.

**What it does not do:**

- **Replace HTTPS.** Whoever can alter the JavaScript in transit can swap the public key.
  WebCrypto also requires a secure context, so with a key set the frontend rejects
  requests on a plain `http` origin other than localhost, rather than sending plaintext.
- **Act as access control.** Anyone can encrypt to the public key, so a decrypted request
  says nothing about who sent it.
- **Hide data from the browser's own user or from XSS.** Plaintext exists in the page.
- **Protect past traffic if the private key leaks.** With the server's key fixed, whoever
  obtains it can decrypt recorded traffic. Keep it as secret as `APP_KEY`.

### 17.1 What is encrypted

| Traffic | With a key |
|---|---|
| JSON body | Encrypted |
| Query string (including one already in the URL) | Encrypted |
| JSON response, including 4xx/5xx | Encrypted when the request sent `X-Dui-Key` with `X-Dui-Encrypted` or `X-Dui-Auth` |
| Bearer token | Sealed, when `withEncryption()` receives it (§17.4) |
| Multipart (text fields and files) | Only with the `multipart` switch (§17.9); otherwise sent as is, with an encrypted response |
| Binary or streamed response (table export) | Encrypted whole, filename dropped (§17.2) |

The URL path and the method stay visible unless paths are hidden (§17.5), and so do
all other headers.

**Not covered, because the browser sends them with no chance to encrypt:** the HTML of a
server-rendered page (with whatever data it rendered), and cookies on a page load, which
includes a token kept in a cookie. A file the browser loads by URL, such as `<img src>`,
is also plain. A CDN in front of the site can read all of these.

### 17.2 Wire format

All binary values are base64.

```jsonc
// JSON body, and JSON response
{ "_dui_enc": 1, "iv": "<12 bytes>", "data": "<ciphertext + 16-byte tag>" }
```

- **Query:** `?_dui_enc=<iv>.<data>` in unpadded base64url. The plaintext is the query
  string itself, parsed with `parse_str`.
- **Download:** `Content-Type: application/vnd.dui-sealed`, whose body is the binary
  `iv + ciphertext + tag` over `<original content type>\n<bytes>`. The caller gets the
  original Blob and names the file itself. The whole file is held in memory on both sides.
- **Multipart:** form fields `_dui_enc=1`, `iv` and `data`, plus one part per file named
  `_dui_file_<n>`, whose content is the binary `iv + ciphertext + tag`. `data` decrypts
  to:

  ```json
  {
    "fields": [["title", "hello"], ["_method", "PUT"]],
    "files": [{ "field": "items[0][photo]", "name": "cat.png", "type": "image/png", "part": "_dui_file_0" }]
  }
  ```

  The backend rebuilds `$request->input()` and `$request->file()` from this, so
  controllers and the `file` validation rule work unchanged.

### 17.3 Behaviour a host should know

- **It is negotiated per request.** A request with no envelope is accepted, and a response
  is encrypted only for a request that sent the header, so mobile apps and webhooks keep
  working. Encryption is not enforced on any route.
- **A request that fails to decrypt, or asks for encryption with no usable `X-Dui-Key`,
  gets a plain `400`** (`message` only), before the controller runs.
- **CORS must allow `X-Dui-Encrypted`, `X-Dui-Key`, `X-Dui-Auth`, `X-Dui-Route` and `X-Dui-Stamp`.** Laravel's default `allowed_headers: ['*']` does.
  A restricted list will fail the browser's preflight on a cross-origin API.
- **The layer encrypts its own requests only.** Everything through `useDynamicUi().http`
  is covered, whichever adapter is behind it, and so is the `platformUrl` branding request.
  A host's direct calls (login, profile, a store's list request) are not. To cover a
  host's client, wrap it:

  ```ts
  import { withEncryption } from "@ariyatech/dynamic-ui";

  const api = withEncryption(rawApi, {
    publicKey: useRuntimeConfig().public.dynamicUi.encryptionPublicKey,
    encryptMultipart: useRuntimeConfig().public.dynamicUi.encryptMultipart,
  });
  ```

  Wrapping a client that also backs `$dynamicUiHttp` is safe: a sealed request is not
  sealed twice.
- **`encryptMultipart` costs memory.** Each file is read fully into browser memory to
  encrypt it, and into server memory to decrypt it. The bar reports the encrypted
  upload, after a pause while the files are encrypted.
- **Rotating the pair breaks open tabs.** A tab holding the old public key gets `400`s
  until it reloads, so deploy both sides together.

### 17.4 The bearer token

With a key set, `withEncryption()` moves an `Authorization` header it receives into a
sealed `X-Dui-Auth` header (`<iv>.<data>` in unpadded base64url). The middleware restores
it before auth runs, so guards and `$request->bearerToken()` work unchanged.

**It can only seal a token it can see.** A token added by a fetch interceptor, behind the
wrapper, still goes out in plain `Authorization`. A host's adapter therefore has to add
the token first and call a wrapped client:

```ts
const api = withEncryption(
  (url, o) => $fetch(url, { baseURL, ...o }),
  { publicKey: useRuntimeConfig().public.dynamicUi.encryptionPublicKey },
);

export default defineNuxtPlugin(() => ({
  provide: {
    dynamicUiHttp: (url, o) =>
      api(url, { ...o, headers: { ...o?.headers, Authorization: `Bearer ${token()}` } }),
  },
}));
```

**A client that attaches its token in an `ofetch` `onRequest` hook** can't use a wrapper,
because that hook runs after the wrapper has finished. Use `encryptionHooks()`, listed after
the hook that sets the token. It also covers every call through that client, with no
change at the call site:

```ts
// Auto-imported from the layer, and set up from env. With no key it does nothing.
const encryption = useEncryptionHooks();

ofetch.create({
  onRequest: [addTokenAndLocale, encryption.onRequest],
  onResponse: [encryption.onResponse, finishLoadingBar],
});
```

A response to a request carrying `X-Dui-Auth` is always encrypted, whether or not it asked,
so a captured token cannot be re-sent to read the answer.

A captured token can't be re-used either: each request carries a single-use stamp (§17.8).

### 17.5 Hiding API paths

Switched on with `hidePaths` (§17.9). Every API call then goes out as `POST /api/_dui` at the API's origin. Its real method and
path travel in a sealed `X-Dui-Route` header (`<iv>.<data>` in unpadded base64url, over
`GET /admin/products`). The middleware restores them before routing, so the matched route's
own middleware, auth, throttling, 404s and 405s apply as on a direct request.

- **It needs the key.** Without one it is off, and the backend has no tunnel at all.
- **The network still sees** the API host, timing and sizes. Cloudflare rules by path no
  longer apply to these calls, and web server logs show one URL for all of them.
- **Page URLs on a full load stay visible.** The browser asks for them before any code runs.
- **A file loaded by URL** (`<img src>`) goes direct, so its path is visible.
- **It must be the last step before the network**, the only place that knows the real base
  URL. `useEncryptionHooks()` and the layer's fallback adapter do this. A host's own
  `withEncryption()` needs `{ hidePaths: true, baseURL }`. A relative URL with no absolute
  base goes direct: still encrypted, with its path visible.
- **The API must be at its origin's root.** `/api/_dui` is fixed, so it has to be reachable
  there and covered by `cors.paths`.

### 17.6 Keeping tokens away from a CDN

A browser sends a cookie with every page load, and a CDN decrypts HTTPS to proxy the site.
So while a key is set, `useAuthToken(name)` keeps the token in `localStorage`, and it leaves
the browser only sealed in an API call. The server can then no longer see who is signed in,
so signed-in pages must render in the browser only:

```ts
// nuxt.config.ts
runtimeConfig: { public: { dynamicUi: {
  clientOnlyHosts: ["panel.example.com"],  // exact hostnames
  clientOnlyPaths: ["account"],            // first path segment, after an optional locale
} } }
```

With no key, `useAuthToken()` is an ordinary cookie and these lists do nothing. Adding or
removing the key moves the token across on the next visit, so nobody is signed out.

The token in `localStorage` outlives the browser session, so set a token expiry on the
backend. Scripts can read it, as they could the cookie, so XSS is no better or worse.

### 17.7 Turning it all off

Remove the two keys and rebuild. The backend then installs no middleware, sends no switches and
shows no Encryption tab, and the frontend sends plain requests, keeps tokens in cookies and
renders every page on the server.

### 17.8 Replay protection

Always on while a key is set. Every request under a client key carries a sealed `X-Dui-Stamp`
(`<iv>.<data>` in unpadded base64url), over this JSON:

```jsonc
{
  "t": 1793900000,   // unix time
  "n": "<32 hex>",   // random id, single use
  "m": "GET",        // the real method
  "p": "/admin/products",  // the real path; the backend matches it by its end
  "q": "<sha256>",   // of the sealed query token, or ""
  "b": "<sha256>",   // of the sealed body's `data`, or ""
  "a": "<sha256>"    // of X-Dui-Auth, or ""
}
```

The backend answers `400` before the controller runs when the stamp is missing, or does not
match the request, or is more than `dynamic-ui.encryption.replay_window` from now (24 hours), or
its id was already used. A captured request can't get a new stamp, because making one under that
client key takes its private key, which never leaves the browser.

- **The window is long on purpose.** Within it the id is what stops a replay, so it only bounds
  how long ids are stored, and a short one would lock out anyone whose clock is hours wrong. A
  clock more than 24 hours off gets a `400` on every request.
- **Ids live in the default cache store,** which every API server must share. A signed-out `GET`
  is not stored, because anyone can make one from scratch.
- **A body that is not sealed is not bound.** With text off (§17.9), a plain body can be altered
  in transit, though the token still can't be re-used.
- **A request that never arrived can still be delivered once,** within the window, by whoever
  held it back.

### 17.9 Choosing what to encrypt

The env holds only the keys. The rest comes with the platform payload (§11), so an admin can
change it with no rebuild:

```jsonc
{ "platform": { "encryption": { "text": true, "multipart": false, "hidePaths": false } } }
```

The package's settings screen shows these on an Encryption tab while a key is set. A host with
its own endpoint sends them with `DynamicPlatform::encryption($text, $multipart, $hidePaths)`,
which sends nothing when there is no key.

- **The first request of a page load is the platform request,** so it can't know the switches
  yet. It is encrypted, and goes to its normal path. With no `platformUrl`: text on, the rest off.
- **`refresh: "platform"`** on the save applies them from the next request.
- **The backend accepts both forms at all times,** so a tab holding old switches keeps working.
- **Text off still seals the token** and still stamps. A response to a request with a sealed
  token or route stays encrypted, or a captured token could be replayed to read it.

---

## 18. Shared components

Components that the end-user apps kept rebuilding (Otlub's Nuxt and Flutter apps,
Pay4Me's storefront, the academies) now live in BOTH renderers. They have the same name,
the same props and read the same server shapes. A project that sends these shapes
can draw the same screen on the web (`@ariyatech/dynamic-ui`, `core/components/shared/`)
and in the phone app (`dynamic_ui`, `lib/src/shared/`).

They carry no project rules. A component takes URLs, rows and callbacks. Cart rules,
lesson access and store looks stay in the project.

### 18.1 Surfaces

| Nuxt | Flutter | Notes |
|---|---|---|
| `NetImage` | `NetImage` | Shimmer while loading, quiet placeholder with no src or on failure. Fills its parent. |
| `SkeletonBlock` | `Skeleton` | Grey loading block, or `lines` bars. |
| `EmptyState` | `EmptyState` | Icon, title, hint, optional action. |
| `SectionHeader` | `SectionHeader` | Title plus a "view all" pill (`to`). |
| `PillChip` | `PillChip` | Selectable chip with optional count. |
| `SegmentedControl` | `Segmented` | Mutually exclusive options. |
| — | `Pressable`, `Glass`, `GlassIconButton`, `CountBadge`, `QuantityStepper`, `toast()` | Touch-only or already covered by CSS on the web. |

### 18.2 App shell

| Nuxt | Flutter | Server shape |
|---|---|---|
| `AppSplash` (existing) | `AppSplash` | The platform payload's name and logo (§11). Both honour `forceAriyaLogo`. |
| `DuiDarkModeToggle` (existing) | `DarkModeToggle` | — |
| `DuiLangDropdown` (existing) | `LanguageSwitcher` | `{code: name}` in each language's own name. |
| `MaintenanceGate` | `AppUpdateGate` | See below. |
| `BaseRecaptcha` (existing) | `verifyHuman(context, pageUrl:)` | The host page posts `{token}` or `{off: true}` to the `RecaptchaChannel` JS channel. `''` means "send without; the API decides". |
| `LegalDocument` | `LegalDocument` | `{title, html, updated_at}`. The HTML goes through `sanitizeHtml()` on the web. |
| `SupportWhatsApp` | `SupportWhatsApp` | A phone number. Digits only reach `wa.me`. With no number there is no button. |

**The update check.** The app accepts either of two answers:

- an `app/version`-style answer: `{update: "required"|"available"|"none", store_url, latest_build, message?, maintenance?, maintenance_message?}`;
- the platform settings' mobile group: `{min_version, latest_version, android_url, ios_url, update_message, maintenance, maintenance_message}`.
  The app compares these with its own version.

A build below the minimum is blocked until it is updated. Below the latest, the app
offers the update: through Google Play's in-app update on Android, otherwise through a
sheet with the store link. "Later" hides that offer until the next release. During
maintenance, both renderers cover the app with a notice and a retry button. A web
build is always the latest version, so the Nuxt gate handles maintenance only.

### 18.3 Commerce

| Component | Props / shape |
|---|---|
| `PriceTag` | `amount`, `currency`, `was`, `note`, `decimals`. The old price shows only when it is higher than `amount`. Latin digits. |
| `StarRating` (existing in Nuxt; in Flutter's `fields.dart`) | `value`, `max`, interactive select. |
| `ReviewsSection` | `listUrl` returns `{[listKey]: {data, last_page}}` or an array. `listKey` may be a dotted path (`teacher.reviews`). Rows: `{id, rating, comment\|body, created_at, student\|customer\|author}`, where the author is `{name, photo_url}` or a plain name. The author may write when `canReview` is set, or when `eligibilityUrl` returns `{can_review: true}`. `submitUrl` receives a POST `{rating, [bodyKey]}`. |
| `FavoriteButton` | `active`. With `toggleUrl` the button flips straight away and POSTs `{value}`. If the request fails, it flips back. With `signInRequired` it emits `signIn` instead. |

### 18.4 Location

| Component | Props / shape |
|---|---|
| `CountryFlagIcon` | An ISO alpha-2 code. Flutter bundles the SVGs. Nuxt loads them from `config.countryFlagUrl`, a template with `{code}` or `{CODE}`. An unknown code, or a web app with no template, shows an ISO chip. Emoji flags are not used, because Windows has no glyphs for them. |
| `CountrySelect` | Rows `{id, name, code}`. A search box appears from 7 countries and matches the name or the ISO code. |

### 18.5 Messaging

| Component | Shape |
|---|---|
| `ConversationList` | `{id, subject\|title, last_message\|latest_message: {body, created_at}, last_message_at, unread_count, counterpart \| participants[{is_me, name, photo_url}]}` |
| `ChatThread` | Messages `{id, body, attachment_url, sender_type, sender_name, created_at}`. A message is the reader's own when `is_mine` is set. Otherwise it is theirs when `sender_type == myType`. Theirs sit at the start side and are grouped by day. Nuxt emits `loadOlder` at the top. |
| `ChatComposer` | Text plus one attachment. Nuxt emits `send({body, attachment})` and the page calls `reset()` once the message is accepted. In Flutter, `onSend` throws to keep the text. |
| `NotificationsBell` (existing in Nuxt) / `NotificationsBell` + `NotificationsInbox` | `{id, title, description, type_label, icon_name, is_read, created_at, action}`. Opening a notification marks it read (`readUrl`, `:id`). |

### 18.6 Messages

The components' words come from the built-in table (`ui.*`, `app.*`, `reviews.*`,
`chat.*`, `favorites.*`, `notifications.*`) in en, ar and ku. A host's own translation
of the same key wins. The Flutter table is generated from the Nuxt one with
`tool/gen_from_nuxt.py`, so a key added here reaches both renderers.

## 19. Versioning

The package's own public API is versioned **by path**, right after `/api`:

| Route | Versioned path | Old path (deprecated alias) |
|---|---|---|
| Platform brand (§11) | `GET /api/v1/platform` | `GET /api/platform` |
| Dynamic pages (§10) | `GET /api/v1/dynamic-page` | `GET /api/dynamic-page` |
| UI settings (admin) | `/api/v1/admin/ui-settings…` | `/api/admin/ui-settings…` |
| Voice transcription (standalone) | `POST /api/v1/<voice.route>` | `POST <voice.route>` |

The paths follow the host's config (`pages.route`, `platform_settings.public_route`,
`platform_settings.api_prefix`, `voice.route`): the version is inserted after their `/api`.

**Why a path, not a header.** An installed mobile app keeps calling the URLs it was built
with for months. A URL that names its contract can be cached, logged and pinned. A change
that would break an old build ships as a new version rather than under it.

### 19.1 The rules

- **Every version in `dynamic-ui.api.versions` is mounted** (`DYNAMIC_UI_API_VERSIONS`,
  comma-separated, oldest first; default `v1`).
- **Route names stay stable.** The first version keeps the names the package always had,
  so `route('dynamic-ui.platform')` now returns `/api/v1/platform`. Later versions are
  prefixed: `v2.dynamic-ui.platform`.
- **Old paths keep working** while `dynamic-ui.api.legacy_paths` is on
  (`DYNAMIC_UI_API_LEGACY_PATHS`, default on). They answer as the **current** version
  (`DYNAMIC_UI_API_VERSION`) and add:

  ```
  Deprecation: true
  Link: <https://api.example.com/api/v1/platform>; rel="successor-version"
  ```

- **Every response says which version answered**, with `X-API-Version: v1`.
- **Ticket portals (§16) are not mounted here.** Their prefix is the host's own route space,
  so the host versions them: `'prefix' => 'v1/customer/tickets'`.

### 19.2 Frontends pin a version

| Renderer | Setting | Default |
|---|---|---|
| Nuxt | `NUXT_PUBLIC_DYNAMIC_UI_API_VERSION` → `dynamicUi.apiVersion` | `v1` |
| Flutter | `DynamicUiConfig.apiVersion` | `v1` |

An unversioned `platformUrl` / `pageResolveUrl` (`…/api/platform`) is pinned to that
version (`…/api/v1/platform`). A URL that already names a version (`…/api/v2/platform`) is
used exactly as written. A URL outside `/api` is the host's own endpoint and is not touched.

### 19.3 Finishing the brand on the server

`PlatformBrand::extend(fn (DynamicPlatform $p) => …)` lets a host fill what the ui-settings
screen left empty, such as a palette from its own settings, without serving its own
`/api/platform`. Return a replacement, or `null` to keep the mutated platform. Extenders run
in registration order on every request.
