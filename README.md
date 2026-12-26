# DynamicUI — Dynamic Forms, Tables & Show

> **Free for non-commercial use.** © Ariya Tech — see [LICENSE](LICENSE). No selling, and no changing the Ariya Tech or DynamicUI name or logo, without written permission. For a commercial licence: https://ariya-tech.net

A small, framework-agnostic toolkit for describing **forms**, **data tables** and
**read-only detail pages** in PHP and shipping them to the frontend as plain JSON.
You build the structure on the server with typed, fluent objects; the frontend
renders it generically.
This is the engine behind CRM-style screens where the set of fields/columns is
data-driven.

Four independent parts:

| Part       | Purpose                                             | Entry point |
|------------|-----------------------------------------------------|-------------|
| **Forms**  | Describe an editable form (create / edit screens)   | `DynamicForm` |
| **Tables** | Describe a searchable/sortable list (index screens) | `SearchableModel::table()` → `DynamicTable` |
| **Show**   | Describe a read-only detail page (tabs + sections)  | `DynamicShow` |
| **Dashboard** | Describe the KPI tiles + widget grid of a dashboard | `DynamicDashboard` |

**Start from the base classes.** `ResourceForm`, `ResourceShow` and `ResourceTable`
(Part 5) wrap the three builders above and absorb the create/edit boilerplate every
host app otherwise rewrites per resource; `ResourcePages` turns them into the four
§10 resolver entry points. Use the raw value objects for one-offs.

Every object serializes through `toArray()` (and `JsonSerializable`), so you can
return them straight from a controller and Laravel emits the JSON.

> **Frontend contract:** the exact JSON shapes the frontend consumes are
> documented separately in [`NUXT_INTEGRATION.md`](NUXT_INTEGRATION.md).

> **Worked examples / cookbook:** [`EXAMPLES.md`](EXAMPLES.md) walks every state
> (index table, create/edit form, detail show) with the full Model + Controller +
> Repository triad — copy-paste it when scaffolding a new resource, and see its
> §9 for extracting DynamicUI as a package into another project.

---

## Directory layout

```
app/DynamicUI/
├── Concerns/
│   └── SerializesToJson.php       # toArray() ⇒ JsonSerializable + toJson(), shared by every DTO
├── enums/
│   ├── DynamicInputTypes.php      # string|email|file|textAria|textEditor|number|color|text|boolean|select|date|datetime-local|time|badge|map
│   │                              #   |orderable_list|rating|tags|list|range|signature|phone|emoji|custom|hidden
│   │                              #   + toggle (a CELL renderer only)
│   ├── CardSlot.php               # title|subtitle|image|badge|body|footer|hidden — where a column lands on a card
│   ├── DynamicPageType.php        # form|tabbed_form|show|table|cards|tree|dashboard|html — what a resolved URL renders as
│   ├── ChartType.php              # line|area|bar|stacked_bar|horizontal_bar|donut|pie|radial — a dashboard chart
│   ├── WidgetWidth.php            # quarter|third|half|two_thirds|three_quarters|full — a widget's share of the 12-col grid
│   ├── ShowFieldType.php          # text|number|money|boolean|date|datetime|badge|link|image|email|phone|color|tags|rating|html|map (show fields)
│   ├── BadgeColor.php             # background/text colour pairs for badges (tables & show)
│   ├── FormMethods.php            # Get|Post|Put|Delete
│   ├── LucideIcons.php            # icon names for actions
│   └── TailwindClasses.php        # colour classes for actions
├── Models/
│   ├── SearchableModel.php        # base Eloquent model: declares table(), derives rules + query
│   ├── Form/
│   │   ├── DynamicForm.php            # the whole form (fluent builder)
│   │   ├── TabbedForm.php            # several independent forms in tabs (FormTab[])
│   │   ├── FormTab.php               # one tab → wraps a DynamicForm
│   │   ├── DynamicInputContainer.php  # groups / repeatable rows / nested sections
│   │   ├── SelectInputValue.php       # one option in a select
│   │   └── Inputs/
│   │       ├── DynamicInput.php       # a single field (base, with type factories)
│   │       ├── SelectInput.php        # a select field (extends DynamicInput)
│   │       ├── MapInput.php           # one map widget → submits latField/lngField
│   │       ├── OrderableListInput.php # drag-sortable list → submits [{id, index}]
│   │       ├── RatingInput.php        # star rating → submits a number
│   │       ├── TagsInput.php          # free-text chips → submits string[]
│   │       ├── ListInput.php          # a list of single values (features[]) → submits an array
│   │       ├── RangeInput.php         # slider → submits a number
│   │       ├── EmojiInput.php         # emoji picker → submits the glyph
│   │       ├── PhoneInput.php         # international phone → submits E.164
│   │       ├── CustomComponentInput.php # host-rendered field (the #custom slot)
│   │       └── SignatureInput.php     # signature pad → submits a base64 PNG data URL
│   ├── Table/
│   │   ├── DynamicTable.php           # the whole table: columns + meta (default sort, page size)
│   │   ├── TableColumn.php            # one column (with type factories)
│   │   ├── ColumnAction.php           # row buttons (edit / show / delete)
│   │   ├── TableFilter.php            # search/sort/paginate engine + filter validation rules
│   │   └── AllowedValuesSelectInput.php # option source for selects (shared by forms & tables)
│   ├── Tree/
│   │   └── DynamicTree.php            # hierarchical view (flat rows + parent_id; the frontend nests them)
│   ├── Show/
│   │   ├── DynamicShow.php            # the whole detail page (header + actions + tabs/sections)
│   │   ├── ShowTab.php                # one tab
│   │   ├── ShowField.php              # one labelled value (with type factories)
│   │   ├── ShowColumn.php             # one column of a TableSection
│   │   ├── ShowAction.php             # a button (page / list-card / table)
│   │   └── Sections/                  # KeyValueSection · ListSection (+ ListItem) · TableSection
│   ├── Dashboard/
│   │   ├── DynamicDashboard.php       # the whole dashboard: stat tiles + a widget grid
│   │   ├── StatCard.php               # one KPI tile (value, trend, sparkline, accent)
│   │   ├── DashboardWidget.php        # abstract frame — title/subtitle/icon/width/link
│   │   ├── ChartWidget.php            # a chart; ChartSeries (cartesian) · ChartSlice (donut/pie/radial)
│   │   ├── ListWidget.php             # a leaderboard; ListWidgetItem = one row
│   │   ├── TableWidget.php            # a static table — wraps a Show\Sections\TableSection verbatim
│   │   ├── HtmlWidget.php             # server-authored markup (sanitized by the frontend)
│   │   └── CalendarWidget.php         # resources × days; CalendarResource · AvailabilityWindow · CalendarEvent
│   └── Page/
│       └── DynamicPage.php            # a whole PAGE resolved from a URL — wraps any of the above (Part 4)
├── Schemas/                       # Part 5 — the base classes to subclass per resource
│   ├── ResourceForm.php           # create/edit form: implement fields() + submitUrl()
│   ├── ResourceShow.php           # detail page: implement title() + sections() OR tabs()
│   ├── ResourceTable.php          # index table: implement columns() (+ dataUrl() for §10)
│   └── ResourcePages.php          # the four §10 entry points: index/create/edit/show
├── Contracts/
│   └── PageResolver.php           # URL ⇒ DynamicPage|null; bindIf, so a host resolver wins
├── Http/Controllers/
│   └── DynamicPageController.php  # GET /api/dynamic-page?path=… ⇒ {"page": …} or a real 404
└── Support/
    └── ConfigPageResolver.php     # the default resolver: path patterns ⇒ handlers, from config
```

---

# Part 1 — Dynamic Forms

## 1.1 Fields

### `DynamicInput` — a single field

Use the type factory + fluent setters. Everything that isn't a select is a
`DynamicInput`.

```php
use App\DynamicUI\Models\Form\Inputs\DynamicInput;

DynamicInput::text('first_name', 'First name')->value($user?->first_name);
DynamicInput::number('price', 'Price')->optional();
DynamicInput::boolean('is_active', 'Active');
DynamicInput::date('valid_from', 'Valid from')->optional();
DynamicInput::time('start_time', 'Start time');   // clock only (HH:MM, no date)
DynamicInput::email('email', 'Email')->value($user?->email);
DynamicInput::color('hex', 'Colour');
DynamicInput::file('avatar', 'Avatar')->optional();
DynamicInput::textarea('notes', 'Notes');
DynamicInput::textEditor('body', 'Body');   // rich-text / WYSIWYG → HTML string
```

Factories: `text` `textarea` `textEditor` `email` `password` `url` `number` `date`
`dateTime` `time` `boolean` `color` `file` `image` `emoji` `rating` `tags` `list` `range`
`signature` `phone` `map` `select` `multiSelect` `orderableList` `customComponent`
(and `make($name, $label)` for the bare String default). **`DynamicInput::` is a
complete entry point** — every type in `DynamicInputTypes` has a factory, so you never
have to know which class backs which type.
`time` is a clock-only field (`HH:MM`, no date); its value validates as `date_format:H:i`.

**`list`** is the `features[]` / `names[]` field — a column of input rows submitting a
plain array of scalars: `DynamicInput::list('features', __('Features'))`. Use
`->itemType(DynamicInputTypes::Number)`, `->maxItems(10)`, `->minItems(1)` as needed, and
cast the column (`protected $casts = ['features' => 'array']`). It differs from `tags`:
tags are deduped chips for short keywords, a list is real input boxes for content, keeps
duplicates, and its order is data. See [`NUXT_INTEGRATION.md`](NUXT_INTEGRATION.md) §2.14.

**`customComponent`** is the escape hatch — a field the server declares but the host
renders through the frontend `#custom` slot:
`DynamicInput::customComponent('coverage', __('Coverage'))->component('coverage-map')->componentProps([...])->value($v)`.
It keeps its position in the form and its value submits under `name`. See
[`NUXT_INTEGRATION.md`](NUXT_INTEGRATION.md) §2.13.

> `textEditor` renders a rich-text / WYSIWYG editor; its submitted `value` is an
> HTML string (so it validates as a string). Render it back on a show page with
> `ShowField`'s `html` type. See [`NUXT_INTEGRATION.md`](NUXT_INTEGRATION.md) §2.1.

Fluent setters (all chainable, all return the field):
`value($v)` · `placeholder($p)` · `required(bool)` · `optional()` · `disabled(bool=true)` ·
`colSpan($n)` · `id($id)` · `type(DynamicInputTypes)`.

> `disabled()` renders the field read-only/non-editable on the frontend (its
> `value` is still submitted) — useful for a locked select like a fixed patient.
> The key is omitted unless true.

> `toArray()` strips falsy values, so a non-required field omits `required`
> rather than sending `false`. The frontend treats a missing key as its default.

### `SelectInput` — a dropdown field

`SelectInput extends DynamicInput`, forces `type = Select`, and adds options +
`multiple`.

```php
use App\DynamicUI\Models\Form\Inputs\SelectInput;
use App\DynamicUI\Models\Form\SelectInputValue;

// Fixed options
SelectInput::make('type', 'Type')
    ->value($coupon?->type)
    ->staticOptions([
        new SelectInputValue(value: 'percentage', text: 'Percentage', selectedValue: $coupon?->type),
        new SelectInputValue(value: 'fixed',      text: 'Fixed',      selectedValue: $coupon?->type),
    ]);

// Options searched from an endpoint
SelectInput::make('parent_id', 'Parent')
    ->optional()
    ->fromTable(route('admin.products.searchCategories'));

// Multi-select
SelectInput::make('tags', 'Tags')->multiple()->fromTable(route('admin.tags.search'));

// Cascading / dependent select (country → city): re-query search_url with the
// chosen country's value whenever the `country` select changes.
SelectInput::make('city', 'City')
    ->fromTable(route('admin.locations.searchCities'))
    ->dependsOn('country', 'country_id');
```

Select-specific helpers: `staticOptions(SelectInputValue[])` ·
`fromTable($searchUrl, $options='')` · `options(AllowedValuesSelectInput)` ·
`multiple(bool=true)` · `dependsOn($inputId, $param=null)` — plus everything
inherited from `DynamicInput`.

> `dependsOn()` needs a table-backed source (call `fromTable()` first) and emits
> a `depends_on` entry the frontend uses to cascade the select; `$param` is the
> query-string key the watched input's value is sent under (defaults to
> `$inputId`). Chain it for multiple parents. Table **filter** selects cascade
> the same way via `AllowedValuesSelectInput::table(...)->dependsOn(...)`. See
> [`NUXT_INTEGRATION.md`](NUXT_INTEGRATION.md) §2.2.

> **Note:** `multiple` and `allowedValues` live **only** on `SelectInput`. A plain
> `DynamicInput` never carries options.

### `OrderableListInput` — a drag-sortable list

The backend sends the **items**; the field submits the **order**.

```php
OrderableListInput::make('order', 'Category order')
    ->fromModels(Category::orderBy('position')->get(), label: 'name', description: 'products_count');
```

Submitted payload — an array of `{ id, index }`, index 0-based, in the arranged order:

```jsonc
{ "order": [ {"id": 7, "index": 0}, {"id": 3, "index": 1}, {"id": 9, "index": 2} ] }
```

Persisting it is a loop:

```php
foreach ($request->validated()['order'] as $row) {
    Category::whereKey($row['id'])->update(['position' => $row['index']]);
}
```

The index is sent **explicitly** rather than implied by array position: array order
survives neither a PHP associative array nor a queue round-trip reliably, and a sort
column is not where you want to find that out. `$row['index']` always means what it says.

`validationRules()` constrains the submitted ids with `Rule::in` to the items it
actually offered — without that, a client could post **any** id and the loop above would
happily write a position onto a row it was never allowed to touch.

Use `->items([...])` directly when the rows aren't models (`id`, `label`, and optional
`description` / `image`).

### `RatingInput` / `TagsInput` / `RangeInput` / `SignatureInput`

```php
RatingInput::make('score', 'Rating')->max(5)->allowHalf();        // submits a number
TagsInput::make('tags', 'Tags')->suggestions(['php','vue'])->maxTags(5);  // submits string[]
RangeInput::make('discount', 'Discount')->bounds(0, 100)->step(5)->unit('%'); // submits a number
SignatureInput::make('signature', 'Sign here')->height(200);      // submits a base64 PNG data URL
```

Each derives its own rules, and each bound is enforced **server-side as well as in the
widget** — the widget only shapes what a user can *do*, while the request body is just
JSON a client can post anything into:

- **rating** → `numeric|min:0|max:<max>` (+ `integer` unless `allowHalf`). The stars only
  offer 1..max, but nothing stops a client posting `999`, which then renders as 999 stars.
- **tags** → `array` + a **per-element** `string|max:<maxLength>`. Without the element
  rule a client can post a 10MB string straight into the column.
- **range** → `numeric|min|max`. The slider can't produce an out-of-range value; the
  request can.
- **signature** → a plain `string`. Deliberately *not* an image rule: on edit the field
  submits the **stored URL** (unchanged), and only a re-signed pad sends a `data:` URL.
  That prefix is how you tell the two apart:

  ```php
  if (Str::startsWith($signature, 'data:image/')) {   // re-signed
      $binary = base64_decode(Str::after($signature, 'base64,'));
      Storage::disk('public')->put($path = "signatures/{$id}.png", $binary);
      $model->update(['signature_url' => Storage::url($path)]);
  }
  // else: untouched — nothing to write.
  ```

`TagsInput` is for values the user **invents**. When the options are known, use
`SelectInput::multiple()`.

### `SelectInputValue` — one option

```php
new SelectInputValue(
    value: 'active',                 // submitted value
    text: 'Active',                  // label shown to the user
    value_translations: [],          // optional per-locale labels
    selectedValue: $model?->status,  // if it equals `value`, the option renders selected
);
```

## 1.2 `DynamicForm` — assembling a form

Build it fluently; fields are added as **objects** (no manual `->toArray()`):

```php
use App\DynamicUI\Models\Form\DynamicForm;
use App\DynamicUI\enums\FormMethods;

public function getDynamicForm(?Coupon $coupon = null): DynamicForm
{
    return DynamicForm::make(
        submitLink: $coupon ? route('admin.coupons.update', $coupon) : route('admin.coupons.store'),
        redirectTo: '/coupons',
    )
        ->method($coupon ? FormMethods::Put : FormMethods::Post)
        ->title($coupon ? trans('orders::admin.edit_coupon') : trans('orders::admin.create_coupon'))
        ->add(DynamicInput::text('code', trans('orders::form.code'))->value($coupon?->code))
        ->add(SelectInput::make('type', trans('orders::form.type'))
            ->value($coupon?->type)
            ->staticOptions([
                new SelectInputValue(value: Coupon::PERCENTAGE_TYPE, text: trans('orders::form.percentage'), selectedValue: $coupon?->type),
                new SelectInputValue(value: Coupon::FIXED_TYPE,      text: trans('orders::form.fixed'),      selectedValue: $coupon?->type),
            ]))
        ->add(DynamicInput::number('value', trans('orders::form.value'))->value($coupon?->value))
        ->add(DynamicInput::boolean('is_enabled', trans('orders::form.is_enabled'))->value($coupon?->is_enabled));
}
```

Builder methods: `make($submitLink, $redirectTo)` · `redirectTo(string|array)` ·
`background(?string)` · `method(FormMethods)` · `title($s)` · `cancelButton(?$s)` ·
`actionButton(?$s)` · `add($fieldOrContainer)` · `addMany(iterable)`.

The same method serves **create** (`$coupon === null`) and **edit** (a model is
passed) — pass `->value($model?->field)` everywhere and the form pre-fills.

### Letting the user pick where to go next

`$redirectTo` is normally a URL. Pass an **array of `RedirectOption`s** instead and
the frontend stops deciding for the user: after the save succeeds it shows those
destinations as buttons — plus **"stay on this page"** — and navigates to whichever
one is tapped.

```php
use AriyaTech\DynamicUI\Models\Form\RedirectOption;
use AriyaTech\DynamicUI\enums\LucideIcons;

DynamicForm::make(
    submitLink: route('admin.invoices.store'),
    redirectTo: [
        RedirectOption::make(trans('invoices::form.back'),  route('nuxt.invoices.index'),           LucideIcons::List),
        RedirectOption::make(trans('invoices::form.pay'),   route('nuxt.payments.create', $invoice), LucideIcons::CreditCard),
        RedirectOption::make(trans('invoices::form.again'), route('nuxt.invoices.create')),
    ],
)
```

`RedirectOption::make($name, $url, ?LucideIcons $icon = null)` · `icon(LucideIcons)`
→ `{ name, url, icon }` (null icon stripped). The frontend drops any entry without
a usable `name`/`url`, and an empty list simply means "no redirect".

### Deciding at save time instead

The schema is built **before** the save, so it can't name a route that depends on
the result. Return a **`redirect_to`** in the store/update response and it wins
over the form's `redirectTo` — same two shapes, so you can answer with one URL or
with a choice:

```php
return response()->json([
    'message'     => trans('invoices::form.saved'),
    'id'          => $invoice->id,
    'redirect_to' => route('nuxt.invoices.show', $invoice),   // or a RedirectOption[]
]);
```

Contract: [`NUXT_INTEGRATION.md` §2.15](NUXT_INTEGRATION.md).

### Translatable fields

`addMany` accepts a collection of field objects:

```php
$languages = TranslationServices::getEnabledLanguagesKeys();

->addMany($languages->map(fn ($lang) => DynamicInput::text(
    "name_translations[$lang]",
    trans('category::form.name', ['locale' => $lang]),
)->value($model?->name_translations[$lang] ?? null)))
```

### Deriving validation rules from the form (DRY)

A form already declares each field's `type` + `required` (+ select options), so it
can produce the matching Laravel rules — no need to re-type the obvious ones in a
`FormRequest`. `DynamicForm::validationRules()` returns rules keyed by dot-notation
name (bracketed names like `name_translations[en]` become `name_translations.en`;
repeatable rows collapse to wildcards like `values.*.is_shown`):

```php
DynamicInput::number('value', 'Value')           // → 'value'  => ['required', 'numeric']
SelectInput::make('type', 'Type')->staticOptions(...)  // → 'type' => ['required', 'string', Rule::in([...])]
SelectInput::make('tags', 'Tags')->multiple()...       // → 'tags' => ['required','array'], 'tags.*' => ['string', Rule::in([...])]
```

Use them as a **base** in a `FormRequest` and merge any extra constraints
(unique, min, regex, …) — your explicit rules win on shared keys:

```php
public function rules(): array
{
    return array_merge(
        app(CouponRepository::class)->getDynamicForm()->validationRules(),
        [
            'code'  => ['required', 'string', Rule::unique('coupons', 'code')->ignore($this->route('coupon'))],
            'value' => ['required', 'numeric', 'min:0'],
        ],
    );
}
```

> Only field/container **objects** contribute (the builder API); a form whose
> inputs were pre-serialized with `->toArray()` can't be introspected. Existing
> hand-written `FormRequest`s were left as-is so their extra constraints aren't
> weakened — adopt this per request where it helps.

## 1.3 `DynamicInputContainer` — groups, nesting & repeatable rows

Groups inputs into a section; can be collapsible, **repeatable** (user adds/removes
whole rows) and nested. Add the container object straight to the form
(`->add(DynamicInputContainer::repeatableWithNested(...))`).

Field definitions are the **same fluent objects** used everywhere else — just
pass `DynamicInput::…` / `SelectInput::…`; the container clones each one per row
and rebases its name to `values[i][field]`:

```php
DynamicInputContainer::repeatableWithNested(
    name: 'values',
    label: trans('product::form.values'),

    // flat fields repeated per row — fluent objects
    inputDefinitions: [
        DynamicInput::boolean('is_shown', 'Shown'),
        SelectInput::make('status', 'Status')->staticOptions([
            new SelectInputValue(value: 'a', text: 'A'),
            new SelectInputValue(value: 'b', text: 'B'),
        ]),
    ],

    // optional nested sub-containers, repeated per row (the field name is the key)
    nestedContainers: [[
        'name'   => 'value_translations',
        'label'  => trans('common.translations'),
        'inputs' => $languages->map(fn ($lang) => DynamicInput::text($lang, "Value ($lang)"))->toArray(),
    ]],

    // existing rows to pre-fill (edit mode); each entry is one row, keyed by field name
    existingData: $model?->values?->map(fn ($v) => [
        'is_shown'           => (bool) $v->is_shown,
        'status'             => $v->status,
        'value_translations' => $v->value_translations,
    ])->toArray() ?? [],
)
```

> **Legacy arrays still work.** Each definition may also be a loose array
> (`['name'=>'status', 'type'=>DynamicInputTypes::Select, 'required'=>true,
> 'allowedValues'=>…]`; nested arrays use `'key'` instead of `'name'`) — handy for
> generated definitions. Objects are preferred for new code. A definition becomes
> a `SelectInput` automatically when its type is `Select` or it carries `allowedValues`.

The submitted payload is an array of rows: `values[0][is_shown]`,
`values[0][value_translations][en]`, `values[1][...]`, …

> A repeatable container renders the **same structure whether empty (create) or
> populated (edit)** — every row, including the empty template, is wrapped in its
> own `name[i]` item sub-container. `repeatableWithTranslations()` is a shortcut
> that auto-adds a `*_translations` nested section for each enabled language.

### `repeatableRows()` — object-native rows (values from the fields)

`repeatableWithNested()` splits things into *field templates* + a parallel
`existingData` map. When you'd rather build each row directly from fluent objects
that **carry their own `->value()`** (and use `DynamicInputContainer` objects for
nested groups), use `repeatableRows()` — names are still rebased to `name[i][field]`:

```php
->add(DynamicInputContainer::repeatableRows(
    name: 'values',
    label: trans('product::form.values'),
    rows: $variety?->values?->map(fn ($v) => [
        DynamicInput::boolean('is_shown', 'Shown')->value((bool) $v->is_shown),
        SelectInput::make('status', 'Status')->value($v->status)->staticOptions([
            new SelectInputValue('a', 'A'),
            new SelectInputValue('b', 'B'),
        ]),
        (new DynamicInputContainer('value_translations', trans('common.translations')))->addInputs(
            $languages->map(fn ($lang) => DynamicInput::text($lang, "Value ($lang)")
                ->value($v->value_translations[$lang] ?? null))->toArray()
        ),
    ])->toArray()
        // "create": one empty template row (fields with no ->value())
        ?: [[
            DynamicInput::boolean('is_shown', 'Shown'),
            SelectInput::make('status', 'Status')->staticOptions([
                new SelectInputValue('a', 'A'),
                new SelectInputValue('b', 'B'),
            ]),
            (new DynamicInputContainer('value_translations', trans('common.translations')))->addInputs(
                $languages->map(fn ($lang) => DynamicInput::text($lang, "Value ($lang)"))->toArray()
            ),
        ]],
))
```

The value comes straight from each input — no `existingData`. For "create" you
pass a single template row of empty fields (the `?: [[…]]` above).

**Nested repeatables are preserved.** A row field may itself be a *repeatable*
`DynamicInputContainer` — the rebasing keeps its `repeatable` flag, so you can put
a repeatable list *inside* a repeatable row. The product **pricing tier** does
this: each tier row (`pricing_tiers[i]`) carries a `features` group whose per-language
child (`features[<lang>]`) is a repeatable list of single-field item rows, so a
feature value submits as `pricing_tiers[i][features][<lang>][j][value]`. Give each
nested item container a bare-index name (`'0'`, `'1'`, …) so it rebases cleanly to
`…[<lang>][j]`; the frontend must render nested repeatables recursively (add/remove
at each level).

## 1.4 `TabbedForm` — several forms in tabs

When one screen needs **more than one form** — e.g. the doctor "edit patient"
page edits the patient's public data in one tab and adds a treatment record in
another — wrap each `DynamicForm` in a `FormTab` and collect them in a
`TabbedForm`. It mirrors `DynamicShow` (header + tabs), but each tab body is an
**independent form** carrying its own `submitLink`/`formMethod`.

```php
use App\DynamicUI\Models\Form\TabbedForm;
use App\DynamicUI\Models\Form\FormTab;
use App\DynamicUI\enums\LucideIcons;

return TabbedForm::make($patient->name, trans('patient::form.edit_patient'), LucideIcons::User)
    ->tab(FormTab::make('public', trans('patient::form.public_data'), $editForm, LucideIcons::IdCard))
    ->tab(FormTab::make('records', trans('patient::show.records'), $recordForm, LucideIcons::FileText, $patient->treatmentRecords()->count()));
```

Builder methods:
- `TabbedForm::make($title, ?$subtitle = null, ?LucideIcons $icon = null)` · `tab(FormTab)` · `addMany(iterable)` · `saveAll(bool)`.
- `FormTab::make($key, $label, DynamicForm $form, ?LucideIcons $icon = null, ?int $count = null)` · `count(?$n)`.

`toArray()` → `{ title, subtitle, icon, saveAll, tabs: [ { key, label, icon, count, form } ] }`
(nulls stripped). Return it under the `data` key just like a plain form — the
frontend detects `data.tabs` and renders a tab bar, each tab a normal form
submitted on its own.

**`saveAll` — the batch save button.** On by default: the frontend shows one
**Save all** button above the tabs that submits every tab in order, ticks each tab
header as it lands, crosses the ones that failed, opens the first failing tab, and
on a second click re-sends **only what's still missing**. Turn it off for a page
whose tabs must be saved deliberately one at a time:

```php
TabbedForm::make($patient->name, trans('patient::form.edit_patient'), LucideIcons::User)
    ->saveAll(false)      // hide the batch button — each tab saves on its own
    ->tab(FormTab::make('public', trans('patient::form.public_data'), $editForm));
```

Tab `key`s double as the **URL hash** the frontend opens on, so keeping them equal
to the show page's tab keys is what makes "I was on tab #3, I hit Edit" land on tab
#3. Full contract: [`NUXT_INTEGRATION.md` §7](NUXT_INTEGRATION.md).

---

# Part 2 — Dynamic Tables (index screens)

A model extends `SearchableModel` and declares its table once via `table()`. The
base class then derives the filter-request validation rules and applies
search/sort/pagination to a query (delegated to `TableFilter`).

## 2.1 Declare the table

```php
use App\DynamicUI\Models\SearchableModel;
use App\DynamicUI\Models\Table\DynamicTable;
use App\DynamicUI\Models\Table\TableColumn;
use App\DynamicUI\Models\Table\AllowedValuesSelectInput;
use App\DynamicUI\enums\BadgeColor;
use App\DynamicUI\enums\DynamicInputTypes;

class Category extends SearchableModel {

    public static function table(string $guard = 'admin'): DynamicTable
    {
        $parentOptions = AllowedValuesSelectInput::table(
            search_url: route('admin.products.searchCategories'),
            options: 'categories,id',
        );

        return DynamicTable::make()
            ->add(TableColumn::text('name_translations', 'name')->displayKey('name'))
            ->add(TableColumn::text('hex_color', 'color')->displayType(DynamicInputTypes::Color))
            ->add(TableColumn::boolean('is_shown_for_customer', 'shown for customer'))
            ->add(TableColumn::select('parent_id', $parentOptions, 'category')
                ->displayKey('parent_name')->link('/categories/:id'))
            ->add(TableColumn::badge('status', 'status')->badgeColors([
                'active'   => BadgeColor::Green,
                'inactive' => BadgeColor::Gray,
            ]))
            ->add(TableColumn::text('products_count')->notSearchable()->notSortable())
            ->add(TableColumn::actions('actions')->notSearchable()->notSortable())
            ->defaultSort('created_at', 'desc')   // optional meta
            ->perPage(25);                         // optional meta
    }
}
```

`table()` is `abstract` on `SearchableModel` — every searchable model implements it.

### `TableColumn`

Factories (each returns a column): `text` · `number` · `boolean` · `date` ·
`select($key, AllowedValuesSelectInput, $displayName=null)` ·
`badge($key, $displayName=null, BadgeColor $color=BadgeColor::Gray)` ·
`actions($displayKey='actions', $displayName=null)`.

Fluent tweaks (presentation only, never re-derive search):
`displayName($s)` · `displayKey($s)` · `displayType(DynamicInputTypes)` ·
`link('/x/:id')` · `image('avatar_url')` · `badgeColors([value => BadgeColor])` ·
`notSearchable()` · `notSortable()` · `hideFromTable()` · `hasAction()` ·
`searchMethods([...])`.

Behaviour worth knowing:

- **Select columns must provide options** (`TableColumn::select(...)`) — the
  constructor throws 500 otherwise (a dropdown filter needs options).
- **`searchMethods` is auto-derived from the type** when you don't override it:
  - `Boolean` / `Select` → `equals`
  - `String` / `TextAria` → `equals`, `contains`, `starts_with`, `ends_with`
  - `Number` / `Date` → `equals`, `higher_or_equal_than`, `lower_or_equal_than`
- **`actions()`** marks the trailing row-actions column.

### Badge columns

`TableColumn::badge()` renders a cell as a coloured pill — ideal for statuses.
Colours come as `{ background_color, text_color }` hex pairs drawn from the
**`BadgeColor`** enum (`App\DynamicUI\enums\BadgeColor`), a curated set of
accessible light-background / dark-text combinations.

```php
use App\DynamicUI\enums\BadgeColor;

// One colour for the whole column:
TableColumn::badge('status', 'Status', BadgeColor::Green);

// Per-value colours (unmapped values fall back to the column's default):
TableColumn::badge('status', 'Status')
    ->badgeColors([
        'active'  => BadgeColor::Green,
        'pending' => BadgeColor::Amber,
        'banned'  => BadgeColor::Red,
    ]);
```

- `badge($key, $displayName=null, BadgeColor $color=BadgeColor::Gray)` — sets the
  column's default pair and makes `type`/`display_type` `badge`.
- `->badgeColors([value => BadgeColor, …])` — optional map for value-specific
  colours. It also flips `display_type` to `badge` **without touching `type`**,
  so you can chain it onto a `select` column to keep the filter dropdown and
  still render pills:

```php
// Status column: filterable as a dropdown, rendered as a coloured pill.
TableColumn::select('status', AllowedValuesSelectInput::static($statusOptions), 'Status')
    ->badgeColors([
        Order::PendingStatus   => BadgeColor::Amber,
        Order::DeliveredStatus => BadgeColor::Green,
        Order::CancelledStatus => BadgeColor::Red,
    ]);
```

Serialized, the column carries `badge` (the default pair) and optional
`badge_colors` (value → pair); the frontend picks `badge_colors[cellValue]` or
falls back to `badge`. Full contract:
[`NUXT_INTEGRATION.md` §3.1.1](NUXT_INTEGRATION.md#311-badge-columns-display_type-badge).
A badge column is still filterable/sortable (defaults to the `equals` filter) —
the colours only affect rendering.

**`BadgeColor` palette** — each case's `toArray()` = `{ background_color, text_color }`:

| Case | Background | Text | | Case | Background | Text |
|------|-----------|------|---|------|-----------|------|
| `Gray`   | `#F3F4F6` | `#1F2937` | | `Green`   | `#DCFCE7` | `#166534` |
| `Red`    | `#FEE2E2` | `#991B1B` | | `Emerald` | `#D1FAE5` | `#065F46` |
| `Orange` | `#FFEDD5` | `#9A3412` | | `Teal`    | `#CCFBF1` | `#115E59` |
| `Amber`  | `#FEF3C7` | `#92400E` | | `Cyan`    | `#CFFAFE` | `#155E75` |
| `Yellow` | `#FEF9C3` | `#854D0E` | | `Blue`    | `#DBEAFE` | `#1E40AF` |
| `Lime`   | `#ECFCCB` | `#3F6212` | | `Indigo`  | `#E0E7FF` | `#3730A3` |
|          |           |           | | `Violet`  | `#EDE9FE` | `#5B21B6` |
|          |           |           | | `Purple`  | `#F3E8FF` | `#6B21A8` |
|          |           |           | | `Pink`    | `#FCE7F3` | `#9D174B` |
|          |           |           | | `Rose`    | `#FFE4E6` | `#9F1239` |

### `DynamicTable`

`make()` · `add(TableColumn)` · `addMany(TableColumn[])` ·
`defaultSort(?$column, $direction='asc')` · `perPage($n)` · `enableExport()` ·
`exportUrl($url)` (sets the export endpoint **and** flips `enableExport` on).

`toArray()` → `{ columns, defaultSort, perPage, searchable, enableExport, exportUrl }`. The
`columns` entries are the per-column arrays; `columnDefinitions()` /
`columnObjects()` expose them for the filter layer.

### Export to Excel

Call `->enableExport()` on the table — the frontend then shows an export button
(`table_data.enableExport === true`) that downloads an `.xlsx`. Wire the endpoint
with `SearchableModel::exportTable()`, which **applies the same filters/sort** as
the index (no pagination) and streams the file:

```php
// model — turn export on (via exportUrl) AND tell the export which resource to
// reuse, so it produces the SAME row shape as index():
public static function table(string $guard = 'admin'): DynamicTable
{
    return DynamicTable::make()->add(/* … */)->exportUrl(route('admin.coupons.export'));
}

public static function indexResource(): ?string
{
    return CouponResource::class;   // the resource index() returns
}

// controller
public function export()
{
    $filters = request()->validate(Coupon::getFilterRequestRules());     // same filters as index()
    return Coupon::exportTable(Coupon::query(), $filters, 'coupons.xlsx');
}

// route
Route::get('coupons/export', [CouponController::class, 'export'])->name('coupons.export');
```

The export uses each visible column's `display_name` as the header and reads
cell values by `display_key` (via `data_get`). Because a column's `display_key`
often points at a **resource-only** key — a translated label, a relation field
(`parent_name`), a formatted number — `exportTable()` first runs the rows through
the model's **`indexResource()`** (the exact resource `index()` returns), so the
export matches what the table shows instead of reading raw model attributes.
Override `indexResource()` on any exporting model (or pass the class as the 4th
arg to `exportTable()`); returning `null` exports raw models. The export also
**never paginates** — every filtered row is included. The `.xlsx` is produced by
**maatwebsite/excel** ([`TableExcelExport`](Support/TableExcelExport.php)); wired
for coupons, products, orders and notifications.

## 2.2 Row actions — `ColumnAction`

```php
use App\DynamicUI\Models\Table\ColumnAction;

ColumnAction::generateActions($model->id, 'category');     // delete + edit + view
ColumnAction::editAction($model->id, 'category');          // route('nuxt.categories.edit')
ColumnAction::showAction($model->id, 'category');          // route('nuxt.categories.show')
ColumnAction::deleteAction($model->id, 'category');        // route('admin.categories.destroy'), emits "deleteButtonClicked"
```

## 2.3 Running the query

The controller hands request filters to `prepareDBQuery`; rules come from
`getFilterRequestRules` (both live on `SearchableModel`, backed by `TableFilter`):

```php
public function index()
{
    $filters = request()->validate(Category::getFilterRequestRules());
    $categories = Category::prepareDBQuery(Category::with('parent')->withCount('products'), $filters);
    return $this->jsonResponse(['categories' => IndexCategoryResource::collection($categories)->resource]);
}

public function indexTableData()
{
    return $this->jsonResponse(['table_data' => Category::table()]);
}
```

`prepareDBQuery` reads `filters[]` (`column`/`method`/`value`), `sort_column`,
`sort_direction`, `per_page`, `current_page`, validates columns/methods against
`table()`, applies wheres + ordering, and returns a `LengthAwarePaginator` (or a
`Collection` with `doPaginate: false`).

### Search-method reference

| Constant            | Value                  | SQL          |
|---------------------|------------------------|--------------|
| `EQUAL`             | `equals`               | `=`          |
| `CONTAINS`          | `contains`             | `LIKE %v%`   |
| `STARTS_WITH`       | `starts_with`          | `LIKE v%`    |
| `ENDS_WITH`         | `ends_with`            | `LIKE %v`    |
| `HigherOrEqualThan` | `higher_or_equal_than` | `>=`         |
| `LowerOrEqualThan`  | `lower_or_equal_than`  | `<=`         |

### Rating & toggle cells

```php
TableColumn::rating('score', 'Rating', max: 5);   // 3 of 5 ⇒ 3 gold stars, 2 gray
TableColumn::toggle('is_active', 'Active', link: '/admin/users/:id/toggle');
```

Both change only the **renderer**, never `type` — so a rating column still filters and
sorts as a number, and a toggle keeps its Yes/No filter dropdown.

### Online status beside a value

Like `->image()`, `->onlineStatus()` decorates the column or field it's called on —
the dot sits next to the name, not in a column of its own:

```php
TableColumn::text('name', 'Name')
    ->image('photo_url')              // avatar…
    ->onlineStatus('online_status');  // …with the dot on its corner (row key)

ShowField::text('Name', $user->name)->onlineStatus($user->is_online);          // true ⇒ online
ShowColumn::make('name', 'Name')->onlineStatus('online_status');               // inside a TableSection
DynamicShow::make($user->name, icon: $user->photo_url)->onlineStatus('away');  // on the header avatar

// Presence from a timestamp: ≤5 min ⇒ online, ≤30 min ⇒ away, else offline.
'online_status' => OnlineStatus::fromLastSeen($user->last_seen_at)->value,
```

A pinging green (online) / yellow (away) / red (busy) dot, or a still gray one
(offline). Labels are translated (`dynamic-ui::status.*`); override some with
`->onlineStatus('online_status', ['online' => 'In class'])`.

The toggle is interactive. Given a `link`, the cell POSTs `{ value: <new> }` there itself
(`:id` substituted from the row), so it persists with no host wiring — the same deal the
delete action gets. Without a link it emits `toggleChanged` for the host to handle. The
flip is optimistic and **reverted if the request fails**, because a switch that stays
flipped after a failure tells the user their change saved when it didn't.

Because all three views share one cell renderer, these work identically in a table row,
a card and a tree node.

## 2.4 Cards view — the same table, re-slotted

A cards view is **not a second schema and not a second endpoint**. It renders the same
`table()` and the same rows; the columns just land in card slots instead of cells. So
filtering, sorting, pagination, export and row actions keep working untouched, and the
frontend can toggle table ⇄ cards with no backend change.

```php
return DynamicTable::make()
    ->add(TableColumn::text('name')->cardTitle()->link('/products/:id'))  // links ⇒ whole card is clickable
    ->add(TableColumn::text('sku')->cardSubtitle())
    ->add(TableColumn::text('image_url')->image('image_url')->cardImage())
    ->add(TableColumn::badge('status')->badgeColors([...])->cardBadge())
    ->add(TableColumn::number('price')->cardBody())
    ->add(TableColumn::number('stock'))                    // no slot ⇒ card body anyway
    ->add(TableColumn::date('created_at')->hideFromCard()) // in the table, not on cards
    ->add(TableColumn::actions('actions'))                 // ⇒ the card footer
    ->enableCards();                                       // advertise the cards view
```

| Method | Slot |
|---|---|
| `cardTitle()` | The heading. With `link()`, the whole card becomes clickable. |
| `cardSubtitle()` | Muted second line. |
| `cardImage()` | The hero image — reads `image()`'s key, else the column's value. |
| `cardBadge()` | A pill in the corner (pair with `badge()` / `badgeColors()`). |
| `cardBody()` | A labelled field in the body — **the default for un-slotted columns**. |
| `cardFooter()` | A muted line in the footer, beside the actions. |
| `hideFromCard()` | In the table, never on a card. |

None of these touch `type`, `searchable` or `sortable`, so a column keeps its filter
dropdown and its sort button. And because an un-slotted column still renders, an
existing table produces usable cards with **no** card metadata at all — declaring slots
just makes it look deliberate.

## 2.5 Tree view — hierarchies (categories, menus)

`DynamicTree` is the tree counterpart of `DynamicTable`, and the rows stay **flat**:
the backend returns the same row list the index endpoint already returns, each carrying
a parent key, and the frontend nests them. No recursive Resource, no eager-load ladder,
no recursive CTE — the existing endpoint, Resource, filters and sorting all keep working.

The trade is explicit: the whole tree loads at once, so serve it **unpaginated**
(`prepareTreeQuery()` does exactly that). Right for categories; wrong for 100k nodes.

`tree()` is **concrete** on `SearchableModel` and returns `null` by default — making it
abstract would break every existing model on upgrade. Only hierarchical models override it:

```php
class Category extends SearchableModel
{
    public static function tree(string $guard = 'admin'): ?DynamicTree
    {
        return DynamicTree::make()
            ->add(TableColumn::text('name'))
            ->add(TableColumn::badge('status')->badgeColors([...]))
            ->add(TableColumn::actions('actions'))       // node buttons; delete is handled for you
            ->parentKey('parent_id')                      // null/absent ⇒ a root node
            ->expandDepth(1)                              // 0 = collapsed, -1 = expand all
            ->reorderable(route('admin.categories.move'), 'position');
    }
}
```

Nodes render their columns with the **same `display_type` dispatch a table row uses**,
so a node can carry badges, links, booleans and an actions column.

The controller:

```php
public function indexTreeData()
{
    return $this->jsonResponse(['tree_data' => Category::tree()]);
}

public function index()   // the SAME endpoint the table uses
{
    $filters = request()->validate(Category::getTreeFilterRequestRules());
    $rows = Category::prepareTreeQuery(Category::query(), $filters);   // never paginated
    return $this->jsonResponse(['categories' => IndexCategoryResource::collection($rows)->resource]);
}

public function move()    // only when reorderable()
{
    Category::moveTreeNode(request()->validate(Category::getTreeMoveRequestRules()));
    return $this->jsonResponse(['message' => __('Moved')]);
}
```

`moveTreeNode()` takes the `{ id, parent_id, position }` the tree POSTs, re-parents the
node and rewrites its new siblings' positions in a transaction (a whole-list rewrite, so
it self-heals gaps and duplicate positions rather than trusting a +1/-1 shift).

It **re-checks the cycle server-side** and throws `422`. The UI already refuses to drop
a node into its own subtree, but this endpoint is reachable without the UI — and a node
made its own ancestor detaches that whole branch from every root, so the subtree just
vanishes from the tree with no error raised anywhere.

---

# Part 3 — Dynamic Show (detail pages)

The third half of the toolkit: describe a **read-only detail page** in PHP and
ship it as JSON, the same way forms and tables work. A repository builds a
`DynamicShow` and the controller returns it; the frontend renders the header,
action buttons, tabs and sections generically.

```php
// controller
public function show($id)
{
    return $this->jsonResponse(['show' => $this->patientRepository->getDynamicShow($id)]);
}
```

A page is **either tabbed** (`->tab(...)`, one panel per tab) **or flat**
(`->section(...)` straight on the page). Every tab/page holds **sections**, and
sections hold **`ShowField`s** (key/value), **`ListItem`s** (cards) or **rows**
(a mini table).

## 3.1 `DynamicShow` — the page

```php
use App\DynamicUI\Models\Show\DynamicShow;
use App\DynamicUI\Models\Show\ShowAction;
use App\DynamicUI\Models\Show\ShowTab;
use App\DynamicUI\enums\LucideIcons;
use App\DynamicUI\enums\TailwindClasses;

DynamicShow::make($patient->name, trans('patient::show.patient'), LucideIcons::User)
    ->action(ShowAction::link(trans('common.edit'), route('nuxt.patients.edit', $patient->id), LucideIcons::Pen))
    ->action(ShowAction::emit(trans('patient::show.delete'), ColumnAction::deleteButtonClickedEventName, LucideIcons::Trash2, TailwindClasses::TextDanger))
    ->tab(/* ShowTab */)
    ->tab(/* ShowTab */);
```

Builder methods: `make($title, ?$subtitle = null, LucideIcons|string|null $icon = null)` ·
`background(?string)` · `action(ShowAction)` · `actions(ShowAction[])` · `tab(ShowTab)` ·
`addMany(ShowTab[])` · `section(ShowSection)` (flat, tab-less pages).
`toArray()` → `{ title, subtitle, icon, background, actions, tabs | sections }`.

### Backdrop: `background()`

Every page-level builder takes an optional backdrop — a hex colour or an image URL:

```php
DynamicForm::make($submitLink, $redirectTo)->background('#0f172a')
TabbedForm::make($patient->name)->background($clinic->brand_color)
DynamicShow::make($tenant->name)->background($tenant->cover_url)
```

Accepted: `#0f172a` / `#fff`, an absolute `http(s)` URL, a base64 `data:image/…`,
or a root-relative `/img/bg.png` — an image is cover-fitted and centred. Anything
else is **ignored** and the surface keeps its default, because the frontend
validates the value before it reaches a `style` attribute rather than
interpolating it (a raw quote or paren would otherwise close the `url()` and let
the rest of the string become CSS). Omit it — or pass `null` — for no backdrop;
the key is then absent from the payload entirely. Contract: `NUXT_INTEGRATION.md`
§2.16 / §6.7.

### Icons: a Lucide case **or** an image URL

Every icon on a detail page — page header, tab, action, section, list item, field —
is typed `LucideIcons|string|null`, so pass the enum case *or* an image URL when a
generic glyph won't do (an uploaded category icon, a tenant logo):

```php
DynamicShow::make($tenant->name, trans('tenant::show.tenant'), $tenant->logo_url)
    ->tab(ShowTab::make('overview', trans('tenant::show.overview'), LucideIcons::User));
```

The frontend decides by the **shape** of the value: absolute `http(s)`, an inline
`data:image/…`, or a leading `/` renders as `<img>`; anything else is looked up as
a Lucide name. A value that is neither (say `javascript:…`) renders nothing — so a
URL you don't control can't become a script sink. Contract:
[`NUXT_INTEGRATION.md` §6.0](NUXT_INTEGRATION.md).

## 3.2 `ShowTab` — a tab

```php
ShowTab::make('appointments', trans('patient::show.appointments'), LucideIcons::Calendar, $patient->appointments_count)
    ->add(/* a section */)
    ->add(/* another section */);
```

`make($key, $label, LucideIcons|string|null $icon = null, ?int $count = null)` ·
`count(?$n)` (optional badge count shown on the tab) · `add(ShowSection)` ·
`addMany(iterable)`.

The tab a page opens on is the one named in the **URL hash**
(`…/patients/9/show#appointments`) — so a reload returns to it, and an `Edit`
action carries it to the edit form's matching tab. Keys are yours; keep them stable
and matched between the show page and its `TabbedForm`.

## 3.3 Sections

Three section types, all implementing `ShowSection`:

### `KeyValueSection` — a grid of labelled fields

```php
use App\DynamicUI\Models\Show\Sections\KeyValueSection;
use App\DynamicUI\Models\Show\ShowField;

KeyValueSection::make(trans('patient::show.contact'), LucideIcons::User)   // 2 columns by default
    ->add(ShowField::text(trans('patient::show.name'), $patient->name)->icon(LucideIcons::User))
    ->add(ShowField::email(trans('patient::show.email'), $patient->email)->icon(LucideIcons::Mail))
    ->add(ShowField::phone(trans('patient::show.mobile'), $patient->mobile)->icon(LucideIcons::Phone))
    ->add(ShowField::boolean(trans('patient::show.verified'), $patient->email_verified_at));
```

`make(?$title = null, ?LucideIcons $icon = null, int $columns = 2)` ·
`add(ShowField)` · `addMany(iterable)`.

### `ListSection` + `ListItem` — a list of cards

```php
use App\DynamicUI\Models\Show\Sections\ListSection;
use App\DynamicUI\Models\Show\Sections\ListItem;

ListSection::make(trans('patient::show.records'), LucideIcons::FileText, trans('patient::show.no_records'))
    ->addMany($patient->treatmentRecords->map(fn ($r) =>
        ListItem::make($r->title, $r->diagnosis, LucideIcons::FileText)
            ->add(ShowField::text(trans('patient::show.doctor'), $r->doctor?->name)->icon(LucideIcons::Stethoscope))
            ->add(ShowField::dateTime(trans('patient::show.created_at'), $r->created_at))));
```

`ListSection::make(?$title = null, ?LucideIcons $icon = null, ?string $emptyText = null)`
— `emptyText` shows when there are no items. `add(ListItem)` · `addMany(iterable)`.
`ListItem::make(?$title = null, ?$subtitle = null, ?LucideIcons $icon = null)` ·
`add(ShowField)` · `addMany(iterable)` · `action(ShowAction)` (a button on the card).

### `TableSection` + `ShowColumn` — a mini table

```php
use App\DynamicUI\Models\Show\Sections\TableSection;
use App\DynamicUI\Models\Show\ShowColumn;
use App\DynamicUI\enums\ShowFieldType;

TableSection::make(trans('patient::show.appointments'), LucideIcons::Calendar, trans('patient::show.no_appointments'))
    ->columns([
        ShowColumn::make('scheduled_at', trans('patient::show.scheduled_at'), ShowFieldType::DateTime),
        ShowColumn::make('doctor', trans('patient::show.doctor')),
        ShowColumn::link('invoice', trans('patient::show.invoice'), route('nuxt.invoices.show', ':id')),
        ShowColumn::badge('status', trans('patient::show.status'), [
            Appointment::STATUS_CONFIRMED => BadgeColor::Blue,
            Appointment::STATUS_COMPLETED => BadgeColor::Green,
        ]),
    ])
    ->rows($appointments->map(fn ($a) => [
        'id'           => $a->id,                 // used by :id placeholders in column links
        'scheduled_at' => $a->scheduled_at,
        'doctor'       => $a->doctor?->name,
        'status'       => $a->status,
    ])->all());
```

`TableSection::make(?$title, ?LucideIcons $icon, ?string $emptyText)` ·
`columns(ShowColumn[])` · `rows(array[])` · `row(array)` · `action(ShowAction)`.
`ShowColumn::make($key, $label, ShowFieldType = Text)` ·
`::badge($key, $label, [value => BadgeColor])` · `::link($key, $label, $href = '')`
(use `:id` in `$href`; it's filled from each row's `id`).

**Sortable columns.** `->sortableColumns(['scheduled_at', 'status'])` restricts the
sort control to those keys — omit the call entirely to make every column
sortable (the default), or pass `[]` to turn sorting off. By default a header
click sorts `rows` in the browser; call `->sortUrl($url)` to have it GET that
URL instead (`sort_column`/`sort_direction` query params, expects back
`{ rows, columns? }`) when the frontend should re-fetch rather than sort what's
already embedded.

## 3.4 `ShowField` — one labelled value

```php
ShowField::text('Name', $user->name)->icon(LucideIcons::User);
ShowField::money('Total', $order->total);              // formatted as currency
ShowField::boolean('Active', $user->is_active);        // yes/no pill
ShowField::date('Born', $user->dob);
ShowField::dateTime('Created', $user->created_at);
ShowField::email('Email', $user->email);
ShowField::phone('Mobile', $user->mobile);
ShowField::image('Avatar', $user->avatar_url);
ShowField::color('Brand', '#7851A9');
ShowField::tags('Roles', ['admin', 'editor']);          // array → chips
ShowField::html('Bio', $user->bio_html);                // renders a textEditor value
ShowField::link('Website', $user->site, $user->site);   // label, value, href
ShowField::badge('Status', $order->status, BadgeColor::Amber);
```

Factories: `text` `number` `money` `boolean` `date` `dateTime` `email` `phone`
`image` `color` `tags($label, array)` `html` `link($label, $value, $href)`
`badge($label, $value, BadgeColor = Gray)`.
Fluent setters: `icon(LucideIcons)` · `href($url)` · `colSpan($n)` (widen the field
in the grid) · `badgeColor(BadgeColor)`.

## 3.5 `ShowAction` — buttons (page top, list card, or table)

Mirrors the table's `ColumnAction`: a button either **links** to a URL (navigate,
or call with an HTTP `method`) or **emits** an event the SPA handles.

```php
// Link to the edit page in the admin Nuxt app:
ShowAction::link(trans('common.edit'), route('nuxt.patients.edit', $patient->id), LucideIcons::Pen);

// Emit an event (confirm dialog → DELETE) — danger styling:
ShowAction::emit(trans('patient::show.delete'), ColumnAction::deleteButtonClickedEventName, LucideIcons::Trash2, TailwindClasses::TextDanger);

// Link that performs a POST instead of navigating:
ShowAction::link('Publish', route('admin.posts.publish', $post), LucideIcons::Send)->method(FormMethods::Post);
```

`link($label, $url, ?LucideIcons $icon = null, ?FormMethods $method = null, TailwindClasses $color = TextPrimary)` ·
`emit($label, $event, ?LucideIcons $icon = null, TailwindClasses $color = TextPrimary)` ·
fluent `icon()` · `color()` · `method()`. Attach to a page (`DynamicShow::action`),
a card (`ListItem::action`) or a table (`TableSection::action`).

## 3.6 Worked example — a tabbed detail page

```php
public function getDynamicShow($id): DynamicShow
{
    $patient = Patient::query()
        ->with(['appointments.doctor', 'treatmentRecords.doctor'])
        ->withCount(['appointments', 'treatmentRecords'])
        ->findOrFail($id);

    return DynamicShow::make($patient->name, trans('patient::show.patient'), LucideIcons::User)
        ->action(ShowAction::link(trans('common.edit'), route('nuxt.patients.edit', $patient->id), LucideIcons::Pen))
        ->action(ShowAction::emit(trans('patient::show.delete'), ColumnAction::deleteButtonClickedEventName, LucideIcons::Trash2, TailwindClasses::TextDanger))
        ->tab(ShowTab::make('overview', trans('common.overview'), LucideIcons::User)
            ->add(KeyValueSection::make(trans('patient::show.contact'), LucideIcons::User)
                ->add(ShowField::text(trans('patient::show.name'), $patient->name)->icon(LucideIcons::User))
                ->add(ShowField::email(trans('patient::show.email'), $patient->email)->icon(LucideIcons::Mail))))
        ->tab(ShowTab::make('records', trans('patient::show.records'), LucideIcons::FileText, $patient->treatment_records_count)
            ->add(ListSection::make(trans('patient::show.records'), LucideIcons::FileText, trans('patient::show.no_records'))
                ->addMany($patient->treatmentRecords->map(fn ($r) =>
                    ListItem::make($r->title, $r->diagnosis, LucideIcons::FileText)
                        ->add(ShowField::text(trans('patient::show.doctor'), $r->doctor?->name))))));
}
```

> Detail pages link to the **admin Nuxt app** via `route('nuxt.{resource}.edit')`
> /`route('nuxt.{resource}.show')` — the same named web routes the table row
> actions use (each module's `routes/web.php`). See
> [`NUXT_INTEGRATION.md`](NUXT_INTEGRATION.md) for the rendered JSON contract.

---

# Part 4 — Dynamic Pages (resolving a whole URL)

Parts 1–3 each describe one *part* of a screen. This part answers the question
before that: **what is this URL?**

Normally the frontend owns that answer — a `pages/products/index.vue` because someone
knew it needed `table_data`, a `pages/products/[id].vue` because someone knew it
needed a `show`. But the schema already describes the whole screen. Those files only
add *which endpoint to call*, and you already know that here.

So a dynamic page inverts it. The frontend registers **one catch-all route**: any URL
no page file claims is sent to you, and whatever you answer with is what renders.
Adding a screen becomes a backend-only change — no new `.vue` file, no frontend
redeploy.

```
GET /api/dynamic-page?path=/products/42&domain=admin.acme.com
→ { "page": { "type": "show", "layout": "admin", "schema": { …your show payload… } } }
→ 404 { "page": null }     when there is no such page
```

The request carries the **user's domain** as well as the path, because you cannot
infer it: the `Host` header you receive is the API's own, and under SSR the caller is
the Nuxt server rather than the browser. So one app serving `admin.acme.com` and
`shop.acme.com` reads `$request->query('domain')` to tell them apart.

## 4.1 `DynamicPage` — describing the page

```php
use AriyaTech\DynamicUI\Models\Page\DynamicPage;
use AriyaTech\DynamicUI\enums\LucideIcons;

class ProductPages
{
    // GET /products
    public function index(Request $request): DynamicPage
    {
        return DynamicPage::table(
                Product::table(),               // the SAME schema indexTableData sends
                route('api.products.index'),    // where the ROWS come from
                'products',                     // the key they sit under
            )
            ->title(__('Products'))
            ->description(__('Everything in the catalogue'))
            ->icon(LucideIcons::Package)
            // Which shell the frontend wraps it in — see §4.2.
            ->layout($request->query('domain') === config('app.admin_domain') ? 'admin' : 'customer');
    }

    // GET /products/{id} — a detail page carries its own title, so none is set here.
    public function show(string $id, Request $request): ?DynamicPage
    {
        $product = Product::find($id);

        // null ⇒ the frontend 404s. Never return an empty page for a missing record.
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

Seven named constructors, one per page type:

| Constructor                  | Renders as                        | Also needs |
|------------------------------|-----------------------------------|------------|
| `::form($form)`              | a `DynamicForm` (Part 1)          |            |
| `::tabbedForm($form)`        | a `TabbedForm` (§1.4)             |            |
| `::show($show)`              | a `DynamicShow` (Part 3)          |            |
| `::table($table, $url, $key)`| rows (Part 2)                     | `$url`     |
| `::cards($table, $url, $key)`| the same schema, as cards (§2.4)  | `$url`     |
| `::tree($tree, $url, $key)`  | a hierarchy (§2.5)                | `$url`     |
| `::html($markup)`            | server-authored markup            |            |

Fluent chrome on all of them: `title()`, `description()`, `icon()`, `background()`,
`layout()`, `meta()`.

**A rows page can name its two endpoints instead of carrying a schema.** A resource
already has both — `index-data` for the columns, `index` for the rows — so a resolver
may hand those over rather than building a table it might not need:

```php
DynamicPage::tableFrom(
    route('admin.products.tableData'),   // index-data → the COLUMNS
    route('admin.products.index'),       // index      → the ROWS
    'products',
);
```

`::cardsFrom()` and `::treeFrom()` are the same for the other two. Inline
`::table()` still wins where the schema depends on the request — a per-tenant column
set, a role-filtered action list — since that also saves a round trip.

> **The wrapped schema is unchanged.** `::table()` emits exactly the `table_data`
> that `indexTableData` emits; `::show()` exactly the `show` your show endpoint
> emits. One payload shape per type, used by both entry points — which is what makes
> a resolved route render through the same frontend component as a hand-routed one,
> with no chance of the two drifting apart.

**Why `$url` is a separate argument.** A `DynamicTable` has never named its own rows
endpoint, because a hand-written page supplied it by knowing its own resource. A
resolved page has no such knowledge, so the descriptor carries it. `$key` names the
response key the rows sit under (`'products'` for `{"products": {"data": […]}}`) —
optional, since the frontend can find the paginated collection itself.

**A tree's `$url` must be unpaginated** (§2.5) — the frontend nests the whole flat
list client-side, so a paginated endpoint silently truncates the hierarchy.

**`title` is ignored for `form`, `tabbedForm` and `show`**, which already render a
heading out of their own schema. Setting one there would draw a second, blank header
above it.

**`layout()` is yours to set, and has to be.** The frontend registers ONE route for
every dynamic page, so a layout fixed there would wrap an admin table and a
customer-facing detail page in the same shell. You are the only side that knows which
a URL is — the same knowledge that picks the page type. Send the name of a layout the
frontend has (`'admin'`, `'customer'`); omit it and the route's fallback applies.

## 4.2 Wiring the routes

```php
// config/dynamic-ui.php
'pages' => [
    'enabled'    => true,
    'route'      => '/api/dynamic-page',    // must match the frontend's resolve URL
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

1. **Declaration order, first hit wins.** Concrete paths go above placeholder ones,
   or `products/{id}` captures the literal `"create"` out of `products/create`.
2. **`{placeholder}` matches one segment**, never a slash — so `products/{id}` does
   not swallow `products/9/edit`.

A handler receives the matched placeholders, then the request — `show($id, $request)`
— and returns a `DynamicPage`, or `null` to fall through to the next pattern.

The route is registered automatically when `enabled` is true, but the shipped
registry is **empty**, so a fresh install answers 404 to everything and changes no
existing behaviour.

> **Put it behind your auth middleware.** A resolver can describe any page in the
> app, so the endpoint should be no more public than the pages it describes.

## 4.3 Resolvers that aren't a config map

An app whose routes live in the database — a CMS, a per-tenant menu — implements the
contract directly:

```php
use AriyaTech\DynamicUI\Contracts\PageResolver;

class DatabasePageResolver implements PageResolver
{
    public function resolve(string $path, Request $request): ?DynamicPage
    {
        $record = CmsPage::where('slug', trim($path, '/'))->first();

        return $record ? DynamicPage::html($record->body)->title($record->title) : null;
    }
}
```

```php
// The package binds its default with bindIf, so a host binding registered first wins.
$this->app->bind(PageResolver::class, DatabasePageResolver::class);
```

`$path` arrives normalized and with any **locale prefix already stripped** —
`/products/42`, never `/ar/products/42` — so a resolver never has to know the
frontend's i18n strategy. The active locale is available as `$request->query('locale')`.

## 4.4 Two things to know about `html` pages

- **The frontend sanitizes them against an allowlist** before rendering: `<script>`,
  `<style>`, `<iframe>`, `<form>` and `<svg>` are dropped with their contents, as are
  every `on*` handler, `style` and `id` attributes, and any URL that isn't
  `http(s):`, `mailto:`, `tel:`, a root-relative path or an anchor. Don't ship markup
  that depends on inline styles or scripts — it will silently not appear.
- **Returning `null` is how you say "not found."** Do not return
  `DynamicPage::html('')` for a missing record; the frontend would render an empty
  page instead of your 404.

---

# Part 5 — Schema base classes (`ResourceForm`, `ResourceShow`, `ResourceTable`)

Parts 1–3 describe the value objects. This part is about the *boilerplate around*
them, which is the same in every host app and is the part that actually goes wrong.

**Prefer these three classes for any resource screen.** Reach for the raw builders
only for a one-off — a report, a settings page, something with no create/edit pair.

## 5.0 What they remove

Every `getDynamicForm(?Model $m)` ever written opens with the same eight lines:

```php
// before
public function getDynamicForm(?Service $service = null): DynamicForm
{
    $form = DynamicForm::make(
        submitLink: $service ? route('admin.services.edit', $service->id) : route('admin.services.create'),
        redirectTo: '/services',
    )
        ->method(FormMethods::Post)
        ->title($service ? trans('clinic::service.edit_service') : trans('clinic::service.create_service'))
        ->actionButton($service ? trans('clinic::service.update') : trans('clinic::service.save'));

    return $form
        ->add(DynamicInput::text('name', trans('clinic::service.name'))->value($service?->name))
        ->add(DynamicInput::number('price', trans('clinic::service.price'))->value($service?->price));
}
```

Five of those lines are a ternary on `$service`, and the interesting content — the
fields — is at the bottom. Written this way the create/edit split is re-derived per
resource, which is exactly why it drifts: one form forgets `->actionButton()`, one
posts an update to the create route, one sets `redirectTo` on create and not on edit.

```php
// after
class ServiceForm extends ResourceForm
{
    protected function submitUrl(mixed $model): string
    {
        return $model
            ? route('admin.services.edit', $model->id)
            : route('admin.services.create');
    }

    protected function redirectTo(mixed $model): string|array|null { return '/services'; }
    protected function createTitle(): ?string { return trans('clinic::service.create_service'); }
    protected function editTitle(mixed $model): ?string { return trans('clinic::service.edit_service'); }
    protected function actionLabel(mixed $model): ?string
    {
        return $model ? trans('clinic::service.update') : trans('clinic::service.save');
    }

    protected function fields(mixed $model): array
    {
        return [
            DynamicInput::text('name', trans('clinic::service.name'))->value($model?->name),
            DynamicInput::number('price', trans('clinic::service.price'))->value($model?->price),
        ];
    }
}
```

Same JSON, byte for byte. What changed is that the create/edit duality is now one
mechanism with one set of tests, and each hook is a named thing you can grep for
across the codebase.

## 5.1 `ResourceForm`

Two required methods, everything else optional.

| Method | Required | Default |
|---|---|---|
| `fields(mixed $model): array` | ✅ | — |
| `submitUrl(mixed $model): string` | ✅ | — |
| `redirectTo(mixed $model)` | | `null` ⇒ stay on the page |
| `method(mixed $model): FormMethods` | | `Post` for both modes |
| `title(mixed $model)` | | `editTitle()` or `createTitle()` |
| `createTitle()` / `editTitle($model)` | | `null`; `editTitle` falls back to `createTitle` |
| `actionLabel($model)` / `cancelLabel($model)` | | `null` ⇒ the frontend's own label |
| `background($model)` | | `null` |
| `finish(DynamicForm $form, $model)` | | returns the form unchanged |

```php
(new ServiceForm)->build();          // create mode  → DynamicForm
(new ServiceForm)->build($service);  // edit mode
(new ServiceForm)->page($service);   // a §10 DynamicPage
(new ServiceForm)->rules();          // the derived FormRequest rules (1.5)
```

**`method()` defaults to POST for both modes.** That is what most of these APIs
actually route — an edit endpoint that accepts a file has to be POST anyway — but a
stricter API overrides one method:

```php
protected function method(mixed $model): FormMethods
{
    return $model ? FormMethods::Put : FormMethods::Post;
}
```

**`rules()` takes the model too**, because build-mode changes the answer: a field
that is required on create may be optional on an edit that already has a value.

## 5.2 `ResourceShow`

One required method, and then **exactly one** of `sections()` or `tabs()`.

| Method | Required | Default |
|---|---|---|
| `title(mixed $model): string` | ✅ | — |
| `sections($model): array` | one of | `[]` — land in a single implicit tab |
| `tabs($model): array` | the two | `[]` — full control |
| `subtitle($model)` / `icon($model)` | | `null` |
| `actions($model): array` | | `[]` |
| `background($model)` | | `null` |
| `finish(DynamicShow $show, $model)` | | unchanged |

Most detail pages are one tab of sections, and writing that longhand means inventing
a tab key and a tab label for a tab nobody will ever see as a tab. `sections()` skips
that — `DynamicShow::section()` puts them in an implicit `overview` tab, which the
frontend renders with no tab bar.

Implementing **both** throws a `LogicException`, loudly and at build time. Picking a
winner silently would make half the page vanish, and the cause is almost always a
half-finished rename.

## 5.3 `ResourceTable`

`SearchableModel::table()` is still right for a table a MODEL owns. `ResourceTable`
is for the other case, which turns out to be most of them: a table whose shape
depends on **who is asking** — a different action set per guard, a column only a
super-admin sees, a create button gated on a permission. A static method has no
constructor to take the guard; a class does.

```php
class ServiceTable extends ResourceTable
{
    public function __construct(private readonly string $guard = 'admin') {}

    protected function columns(): array
    {
        return [
            TableColumn::text('name'),
            TableColumn::money('price'),
            TableColumn::actions('actions'),
        ];
    }

    protected function createUrl(): ?string
    {
        return $this->guard === 'admin' ? route('nuxt_admin.services.create') : null;
    }

    protected function dataUrl(): ?string { return route('admin.services.index'); }
}
```

| Method | Required | Default |
|---|---|---|
| `columns(): array` | ✅ | — |
| `dataUrl()` | for `page()` | `null` |
| `dataKey()` | | `null` — the frontend finds the collection |
| `createUrl()` / `createLabel()` | | `null` ⇒ no create button |
| `exportUrl()` / `editableUrl()` | | `null` |
| `defaultSort()` | | `null`; `['created_at', 'desc']` |
| `perPage()` | | `null` |
| `enableCards()` | | `false` |
| `finish(DynamicTable $table)` | | unchanged |

`page()` throws when `dataUrl()` is unimplemented, rather than emitting a descriptor
with a null rows endpoint — that renders an empty table and no error, which is a long
way to debug from.

## 5.4 `ResourcePages`

The other three describe a screen. This one answers a **URL** — it is what
`config/dynamic-ui.php → pages.resolvers` points at, and it turns a schema into a
`DynamicPage` with the right title, icon and layout on it.

```php
class ServicePages extends ResourcePages
{
    protected function title(): string { return trans('clinic::service.services'); }
    protected function icon(): LucideIcons|string|null { return LucideIcons::Stethoscope; }

    protected function resourceTable(): ?ResourceTable { return new ServiceTable; }
    protected function resourceForm(): ?ResourceForm   { return new ServiceForm; }
    protected function resourceShow(): ?ResourceShow   { return new ServiceShow; }

    protected function find(string $id): mixed { return Service::find($id); }
}
```

```php
'services'           => [ServicePages::class, 'index'],
'services/create'    => [ServicePages::class, 'create'],
'services/{id}/edit' => [ServicePages::class, 'edit'],
'services/{id}/show' => [ServicePages::class, 'show'],
```

| Method | Required | Default |
|---|---|---|
| `title(): string` | ✅ | — |
| `resourceTable()` / `resourceForm()` / `resourceShow()` | | `null` |
| `tableSchema()` / `formSchema($model)` / `detailSchema($model)` | | built from the three above |
| `find(string $id)` | for `edit`/`show` | `null` ⇒ 404 |
| `icon()` / `layout()` / `dataUrl()` / `dataKey()` / `asCards()` | | `null` / `false` |

**Every host had written this.** The four methods are the same four everywhere, and
the two details that are easy to get wrong are the two that are invisible when wrong:

- **A missing record must return `null`**, which the frontend renders as its own 404.
  An empty show page looks like a record that exists and has no data.
- **A `TabbedForm` must not be wrapped as a `form`.** That descriptor renders a blank
  screen, because the payload has `tabs` where the renderer wants `inputs`.

Two naming notes. The show hook is `detailSchema()`, not `showSchema()`: it returns the
schema where `show()` returns the page, and `showSchema(Model $record)` is a name hosts
already have with a *narrower* parameter type — which PHP forbids as an override of
`mixed`, so reusing it would fatal every such host at boot.

And unlike the other three, **nothing here is final**. A resolver entry point
legitimately diverges — a tree index that appends `?per_page=0`, a show that needs a
second query, a create only one role can reach. There is one right way to assemble a
form; there is no equivalent claim about answering a URL.

## 5.5 They compose into a resolver

The three `page()` methods are what make a §10 resolver a one-liner per screen:

```php
// config/dynamic-ui.php → pages.resolvers
'services'            => fn ()    => (new ServiceTable)->page(),
'services/create'     => fn ()    => (new ServiceForm)->page(),
'services/{id}/edit'  => fn ($id) => (new ServiceForm)->page(Service::findOrFail($id)),
'services/{id}/show'  => fn ($id) => (new ServiceShow)->page(Service::findOrFail($id)),
```

Four lines, and the whole resource is routable with no frontend change at all.

## 5.6 What is deliberately NOT in them

- **No queries.** A schema class describes a screen; it does not fetch the record.
  The Repository loads the model and hands it in. Keeping the two apart is what lets
  the same `ServiceShow` render a model loaded with different eager-loads by
  different callers.
- **No `Model` type hint.** `$model` is `mixed`, because a form is routinely built
  from something that is not a model — a settings array, a DTO, a request in
  progress — and nothing in the base class calls a model method. Narrow it in your
  subclass's docblock.
- **No override of `build()`.** It is `final`. The hooks are the extension surface;
  a subclass that reimplements the assembly is how one of them silently stops being
  applied.

---

# Enums

- **`DynamicInputTypes`** — `String` `Email` `File` `TextAria` `TextEditor`
  `Number` `Color` `Text` `Boolean` `Select` `Date` `DateTime` `Time` `Badge`. Shared by
  form fields (`type`) and table columns (`type` / `display_type`).
- **`ShowFieldType`** — `Text` `Number` `Money` `Boolean` `Date` `DateTime` `Badge`
  `Link` `Image` `Email` `Phone` `Color` `Tags` `Html`. The render type of a
  `ShowField` / `ShowColumn` on a detail page.
- **`BadgeColor`** — background/text colour pairs for badge cells & fields (see the
  palette table in §2.1); used by `TableColumn::badge()`, `ShowColumn::badge()` and
  `ShowField::badge()`.
- **`FormMethods`** — `Get` `Post` `Put` `Delete`; the verb a `DynamicForm` (or a
  `link` `ShowAction`/`ColumnAction`) submits with.
- **`ShowFieldType`** also gains **`Rating`** (gold stars out of `max`), and
  **`DynamicInputTypes`** gains `Rating` `Tags` `Range` `Signature` `OrderableList`
  (form inputs) plus `Toggle` (a cell renderer only).
- **`CardSlot`** — `Title` `Subtitle` `Image` `Badge` `Body` `Footer` `Hidden`; where a
  `TableColumn` lands when the table is rendered as cards (§2.4). An un-slotted column
  falls into `Body`, so cards work with no annotation at all.
- **`LucideIcons` / `TailwindClasses`** — icon names / colour classes for
  `ColumnAction` and `ShowAction` (and section/field/tab icons).

---

# Quick reference

| I want to…                                   | Use |
|----------------------------------------------|-----|
| A text/number/date/boolean/file/color field  | `DynamicInput::text()` / `::number()` / … |
| A dropdown (single or multiple)               | `SelectInput::make()->staticOptions()` / `->fromTable()` |
| Dropdown option source                        | `AllowedValuesSelectInput::static([...])` / `::table($url)` |
| One option inside a dropdown                  | `SelectInputValue` |
| Group fields / add-many rows / translations   | `DynamicInputContainer::repeatableWithNested()` |
| The whole create/edit form                    | `DynamicForm::make()->add(...)` |
| Several forms in tabs (one screen)            | `TabbedForm::make()->tab(FormTab::make($key, $label, $form))` |
| A drag-sortable list (submits `id` + `index`) | `OrderableListInput::make()->fromModels(...)` |
| A star rating / free-text chips / a slider / a signature | `RatingInput::` / `TagsInput::` / `RangeInput::` / `SignatureInput::` |
| Stars in a table cell (3 gold, 2 gray)        | `TableColumn::rating('score', max: 5)` |
| An online/away/busy/offline dot by a name     | `->onlineStatus('online_status')` on the column / field / show |
| A flippable switch in a table cell            | `TableColumn::toggle('is_active', link: '/admin/users/:id/toggle')` |
| A searchable/sortable index table             | extend `SearchableModel`, implement `table()` |
| One table column                              | `TableColumn::text()` / `::select()` / `::badge()` / `::actions()` |
| A coloured status pill column                  | `TableColumn::badge('status', color: BadgeColor::Green)->badgeColors([...])` |
| Edit/show/delete row buttons                  | `ColumnAction::generateActions()` |
| The same table rendered as **cards**          | `->enableCards()` + `TableColumn::…->cardTitle()` / `->cardImage()` / … |
| A **tree** (categories, menus)                | override `tree()` → `DynamicTree::make()->parentKey('parent_id')` |
| Drag to re-order / re-parent tree nodes       | `DynamicTree::…->reorderable($url, 'position')` + `Model::moveTreeNode()` |
| The whole read-only detail page               | `DynamicShow::make()->tab(...)` / `->section(...)` |
| A tab on a detail page                        | `ShowTab::make($key, $label, $icon, $count)` |
| A labelled value / a card list / a mini table | `KeyValueSection` / `ListSection` + `ListItem` / `TableSection` |
| One value on a detail page                     | `ShowField::text()` / `::money()` / `::badge()` / `::rating()` / … |
| A button on a detail page/card/table          | `ShowAction::link()` / `ShowAction::emit()` |

---

# Known issues / follow-ups

- **Filter validation quirks (fixed):** `TableFilter::validationRules()` now
  `implode(',', $methods)` for the `in:` method rule and attaches the select-value
  `Rule::in`/`Rule::exists` to the `.value` rule (not `.method`). `datetime-local`
  fields also validate as `date` (both in form `FormRequest`s and table filters),
  where they previously fell through to `string`.
- **`FormMethods::Get`** previously had the backing value `'STRING'` (a typo);
  it is now `'GET'`. Nothing referenced it, so this is safe.

---

# Claude Code skills

This repo includes **Claude Code skills** (`.claude/skills/`) — structured prompts
that teach [Claude Code](https://docs.anthropic.com/en/docs/claude-code) how to
perform repo-specific tasks correctly. When Claude Code is opened in this directory
it loads the skills automatically. You can invoke them by name with the `/` command
or just describe what you want and Claude will match the right skill.

# Part 6 — Database backup to Telegram

The package ships a backup command and schedules it for you. Since **v1.12.0**
the bot, the frequency and the retention are admin settings rather than env.

## 6.1 What runs by itself

Installing the package registers `dynamic-ui:backup-telegram` and schedules it.
A fresh install gets a daily dump pushed to a Telegram chat with no wiring at
all — the baked-in bot in the private secrets file is the fallback.

Nothing about that changed in 1.12.0. Every settings column is nullable and
every read is `row ?? config`, so an install that never opens the screen behaves
exactly as it did before the table existed.

## 6.2 The three settings

| Setting | Meaning |
|---|---|
| `telegram_token` / `telegram_chat_id` | Which bot, which chat. Blank = fall back to config/env. |
| `times` | When to send, e.g. `2:30 am`, `7:00 pm`, `8pm`. The **schedule is derived from these.** |
| `zip_password` | Encrypts the archive (AES-256). Blank = the dump is sent in the clear. |
| `keep_last` | How many backup messages stay in the chat. `0` = keep everything. |

`times` takes what a person would write. `19:00`, `7:00 pm` and `8pm` all land
as `H:i`; an entry that cannot be parsed is dropped rather than failing the save,
because a blank row is how a list says "no more".

They are grouped by minute into one cron expression each. A cron has a single
minute field, so `02:30` and `19:00` cannot share one — but the common
all-on-the-hour case still collapses to a single `0 19,20 * * *`. An install with
no times keeps the slot from its configured `schedule` cron.

`zip_password` forces compression, since the encryption lives in the ZIP
container. **If this PHP cannot encrypt** — no `ext-zip`, or libzip < 1.2 — the
command **fails** instead of sending the dump unprotected. A silent fallback to
`.sql.gz` would put a plaintext database in a chat the admin believed was
encrypted. Note ZIP encrypts the content, never the file list.

`keep_last` defaults to `0`. Pruning issues `deleteMessage` against a chat the
package does not own, so it is opt-in rather than something discovered after the
history is gone. Pruning is best effort: it runs after a successful upload and
never fails the backup.

## 6.3 Wiring the screen

The package owns the form and the save; **the host owns the route**, because the
package has no idea what your admin URLs or middleware look like.

```php
// routes — your admin guard, your prefix
Route::get('backup-settings', [BackupSettingsController::class, 'form'])->name('…');
Route::put('backup-settings', [BackupSettingsController::class, 'update'])->name('…');

// the form
use AriyaTech\DynamicUI\Schemas\Backup\BackupSettingsForm;
use AriyaTech\DynamicUI\Support\BackupSettingsWriter;
use AriyaTech\DynamicUI\Models\Backup\BackupSetting;

public function form()
{
    return response()->json([
        'data' => (new BackupSettingsForm(
            submitUrl: route('admin.backup-settings.update'),
            redirectTo: '/backup-settings',
        ))->build(BackupSetting::current()),
    ]);
}

public function update(Request $request)
{
    BackupSettingsWriter::save(
        $request->validate(BackupSettingsWriter::rules())
    );

    return response()->json(['message' => trans('dynamic-ui::backup.updated')]);
}
```

Gate the route behind whatever your admin permissions are. A bot token is a
credential.

## 6.4 The secrets are never echoed back

`BackupSettingsForm` renders a **placeholder** for the token and the archive
password, never the stored value: this form is returned to anyone with settings
access, and a secret in a response body is a secret in a log, a proxy cache and
a screen share.

That is why a **blank value means "keep the stored one"** — on the wire,
"unchanged" and "cleared" are the same empty string. Wiping a token the admin
never saw because they edited the chat id is the worse failure, and for the
password it is worse still: every future dump would go out unencrypted while the
screen still looked configured. Clearing either is explicit: submit `-`.

---

# Part 7 — Platform settings screen

A ready-made "edit the platform" screen — name, contact details, colour preset,
interface style (the UI theme, §11.11), light and dark logos and favicons — that
feeds the §11 brand endpoint. It is
**off by default**. Turn it on with one env line:

```dotenv
ALLOW_EDIT_PLATFORM_SETTING=true
# Your ADMIN guard — the screen changes what every visitor sees.
DYNAMIC_UI_PLATFORM_SETTINGS_MIDDLEWARE=api,auth:admins-api
```

and run `php artisan migrate` (the `dynamic_ui_platform_settings` table is loaded
by the package, like the backup tables). That is the whole job — the package adds:

| What | Where |
|---|---|
| Form endpoint | `GET /api/admin/ui-settings/form` — a `TabbedForm`, one tab per group |
| Save endpoint | `PUT\|POST /api/admin/ui-settings` — sparse `settings[key]` / `files[key]`; answers `refresh: "platform"` when the brand changed |
| Brand endpoint (§11) | `GET /api/platform`, unauthenticated |
| Dynamic page (§10) | resolver for `/ui-settings`, prepended to `pages.resolvers` |
| Sidebar link | appended to the `panel` sidebar's Settings group (the first group with the `Settings` icon), or a new Settings group |

Every value is in `config('dynamic-ui.platform_settings')` — the path, API prefix,
middleware, layout and upload folder. Set `ability` to a Gate ability and the
endpoints answer 403, the page 404s and the sidebar leaves the link out for anyone
it denies.

**The host wins every overlap**, so switching this on in an app that already built
the screen by hand changes nothing it had: a resolver it registered for the same
path is kept, a sidebar item already linking there is not duplicated, and its own
`/api/platform` route (registered after the package) replaces this one. Set
`DYNAMIC_UI_PLATFORM_ROUTE=` (empty) to skip the brand endpoint outright, or call
`->withoutPlatformSettings()` on a `DynamicSidebar` to keep the link off it.

The URLs were `platform-settings` before 1.20.0 — the frontend path, the form
endpoint and the save endpoint all moved to `ui-settings`. The route NAMES
(`dynamic-ui.platform-settings.*`), the config key and the env names are unchanged;
a host that pinned `DYNAMIC_UI_PLATFORM_SETTINGS_PATH` keeps its own path.

The *Theme* tab carries two independent selects: the colour preset (`theme.preset`)
and the interface style (`theme.ui`, one of `DynamicPlatform::UI_THEMES`). Either
left on "default" is simply absent from the brand payload, and the frontend keeps
its own palette / its default look.

The fields live in `Support\PlatformSettingsSchema`. There are no raw colour
fields on purpose: the preset is the one colour control, because a host that
offered both found the raw colours silently overrode the preset. Uploads accept
jpg, png, webp and ico — not SVG, which can carry script and is served from your
origin to every visitor.

---

# Part 8 — Encryption

Optional encryption of API traffic on top of HTTPS, for when something between the browser and the
API can read HTTPS, such as a CDN. **Off until a key is set, and removing it restores everything:**
with no key the middleware isn't installed at all.

```bash
php artisan dynamic-ui:encryption-keys   # once: it prints both keys as a pair
```

```env
DYNAMIC_UI_ENCRYPTION_PRIVATE_KEY=...              # Laravel. Secret, like APP_KEY.
NUXT_PUBLIC_DYNAMIC_UI_ENCRYPTION_PUBLIC_KEY=...   # Nuxt. Safe to ship to browsers.
```

Controllers, auth and validation need no changes: the middleware restores each request before they
run, and refuses any request that was replayed or altered. What gets encrypted is chosen on the
settings screen's Encryption tab. A host with its own platform endpoint sends the choice itself:

```php
DynamicPlatform::make($name)->encryption($text, $multipart, $hidePaths);
```

Check these before turning it on:

- `cors.paths` covers `/api/_dui`, and `cors.allowed_headers` allows the `X-Dui-*` headers.
- The default cache store is shared by every API server, because it remembers used requests.
- Token expiry is set, because the frontend then keeps tokens in `localStorage`.

The full guide is `wiki/Encryption.md`, and the wire format is `NUXT_INTEGRATION.md` §17.

---

## Available skills

| Skill | Trigger | What it does |
|---|---|---|
| **`release`** | `/release`, or "bump the version", "push v1.1.x" | Updates `CHANGELOG.md`, commits, tags **`v`-prefixed** (`v1.1.4`), and pushes. |
| **`using-dynamic-ui`** | `/using-dynamic-ui`, or "how do I add a field/column" | Explains how to use the package — build forms, tables, show pages, trees in PHP and return them as JSON. |

## How it works

Each skill lives in its own directory under `.claude/skills/` with a `SKILL.md`
file. The frontmatter (`name`, `description`) tells Claude when to activate the
skill. The body is the instruction set Claude follows.

```
.claude/
└── skills/
    ├── release/
    │   └── SKILL.md        # release checklist (changelog → tag → push)
    └── using-dynamic-ui/
        └── SKILL.md        # PHP builder API guide for host apps
```

## Writing your own skill

Create a new directory under `.claude/skills/` with a `SKILL.md`:

```markdown
---
name: my-skill
description: One-line description of when this skill should activate.
---

# Instructions for Claude

Step-by-step instructions Claude will follow when the skill is invoked.
```

The `description` field is what Claude uses to decide whether a user's request
matches the skill, so make it specific. See the
[Claude Code docs](https://docs.anthropic.com/en/docs/claude-code) for the full
skill authoring guide.
