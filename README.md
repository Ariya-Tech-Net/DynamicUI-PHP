# DynamicUI — Dynamic Forms, Tables & Show

A small, framework-agnostic toolkit for describing **forms**, **data tables** and
**read-only detail pages** in PHP and shipping them to the frontend as plain JSON.
You build the structure on the server with typed, fluent objects; the frontend
renders it generically.
This is the engine behind CRM-style screens where the set of fields/columns is
data-driven.

Three independent parts:

| Part       | Purpose                                             | Entry point |
|------------|-----------------------------------------------------|-------------|
| **Forms**  | Describe an editable form (create / edit screens)   | `DynamicForm` |
| **Tables** | Describe a searchable/sortable list (index screens) | `SearchableModel::table()` → `DynamicTable` |
| **Show**   | Describe a read-only detail page (tabs + sections)  | `DynamicShow` |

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
│   ├── DynamicInputTypes.php      # string|email|file|textAria|textEditor|number|color|text|boolean|select|date|datetime-local|time|badge
│   ├── ShowFieldType.php          # text|number|money|boolean|date|datetime|badge|link|image|email|phone|color|tags|html (show fields)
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
│   │       └── SelectInput.php        # a select field (extends DynamicInput)
│   ├── Table/
│   │   ├── DynamicTable.php           # the whole table: columns + meta (default sort, page size)
│   │   ├── TableColumn.php            # one column (with type factories)
│   │   ├── ColumnAction.php           # row buttons (edit / show / delete)
│   │   ├── TableFilter.php            # search/sort/paginate engine + filter validation rules
│   │   └── AllowedValuesSelectInput.php # option source for selects (shared by forms & tables)
│   └── Show/
│       ├── DynamicShow.php            # the whole detail page (header + actions + tabs/sections)
│       ├── ShowTab.php                # one tab
│       ├── ShowField.php              # one labelled value (with type factories)
│       ├── ShowColumn.php             # one column of a TableSection
│       ├── ShowAction.php             # a button (page / list-card / table)
│       └── Sections/                  # KeyValueSection · ListSection (+ ListItem) · TableSection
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

Factories: `text` `textarea` `textEditor` `email` `number` `date` `dateTime`
`time` `boolean` `color` `file` (and `make($name, $label)` for the bare String default).
`time` is a clock-only field (`HH:MM`, no date); its value validates as `date_format:H:i`.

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

Builder methods: `make($submitLink, $redirectTo)` · `method(FormMethods)` ·
`title($s)` · `cancelButton(?$s)` · `actionButton(?$s)` · `add($fieldOrContainer)` ·
`addMany(iterable)`.

The same method serves **create** (`$coupon === null`) and **edit** (a model is
passed) — pass `->value($model?->field)` everywhere and the form pre-fills.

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
- `TabbedForm::make($title, ?$subtitle = null, ?LucideIcons $icon = null)` · `tab(FormTab)` · `addMany(iterable)`.
- `FormTab::make($key, $label, DynamicForm $form, ?LucideIcons $icon = null, ?int $count = null)` · `count(?$n)`.

`toArray()` → `{ title, subtitle, icon, tabs: [ { key, label, icon, count, form } ] }`
(nulls stripped). Return it under the `data` key just like a plain form — the
frontend detects `data.tabs` and renders a tab bar, each tab a normal form
submitted on its own. Full contract:
[`NUXT_INTEGRATION.md` §7](NUXT_INTEGRATION.md).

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

Builder methods: `make($title, ?$subtitle = null, ?LucideIcons $icon = null)` ·
`action(ShowAction)` · `actions(ShowAction[])` · `tab(ShowTab)` ·
`addMany(ShowTab[])` · `section(ShowSection)` (flat, tab-less pages).
`toArray()` → `{ title, subtitle, icon, actions, tabs | sections }`.

## 3.2 `ShowTab` — a tab

```php
ShowTab::make('appointments', trans('patient::show.appointments'), LucideIcons::Calendar, $patient->appointments_count)
    ->add(/* a section */)
    ->add(/* another section */);
```

`make($key, $label, ?LucideIcons $icon = null, ?int $count = null)` · `count(?$n)`
(optional badge count shown on the tab) · `add(ShowSection)` · `addMany(iterable)`.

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
| A searchable/sortable index table             | extend `SearchableModel`, implement `table()` |
| One table column                              | `TableColumn::text()` / `::select()` / `::badge()` / `::actions()` |
| A coloured status pill column                  | `TableColumn::badge('status', color: BadgeColor::Green)->badgeColors([...])` |
| Edit/show/delete row buttons                  | `ColumnAction::generateActions()` |
| The whole read-only detail page               | `DynamicShow::make()->tab(...)` / `->section(...)` |
| A tab on a detail page                        | `ShowTab::make($key, $label, $icon, $count)` |
| A labelled value / a card list / a mini table | `KeyValueSection` / `ListSection` + `ListItem` / `TableSection` |
| One value on a detail page                     | `ShowField::text()` / `::money()` / `::badge()` / … |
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
