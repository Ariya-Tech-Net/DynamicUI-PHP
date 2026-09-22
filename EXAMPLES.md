# DynamicUI — Examples & Cookbook

A **data-driven admin UI toolkit**. Your backend describes each screen — an index
table, a create/edit form, a detail page — as plain PHP objects that serialize to
JSON; a generic frontend renders them. You never hand-roll panel screens or
bespoke JSON: you declare **columns**, **inputs**, and **fields**, and the same
contract drives every resource.

This document is a **copy-paste cookbook**. For each of the three "states" it
shows the full **Model + Controller + Repository** triad (plus Request, Resource,
Routes). For the exhaustive API and the frontend JSON contract see:

- [`README.md`](README.md) — full builder API reference.
- [`NUXT_INTEGRATION.md`](NUXT_INTEGRATION.md) — the emitted JSON contract the frontend consumes.

---

## Table of contents

1. [Mental model](#1-mental-model)
2. [The three states at a glance](#2-the-three-states-at-a-glance)
3. [State 1 — Index / list table](#3-state-1--index--list-table)
4. [State 2 — Create / edit form](#4-state-2--create--edit-form)
5. [State 2b — Tabbed form (several forms on one screen)](#5-state-2b--tabbed-form)
6. [State 3 — Detail / show page](#6-state-3--detail--show-page)
7. [The complete triad, end to end](#7-the-complete-triad-end-to-end)
8. [Reference tables](#8-reference-tables)
9. [Using DynamicUI as a package in another project](#9-using-dynamicui-as-a-package-in-another-project)
10. [State 4 — One route for every screen](#10-state-4--one-route-for-every-screen-dynamicpage)
11. [Two worked dynamic-page examples](#11-two-worked-dynamic-page-examples)
12. [State 5 — A dashboard](#12-state-5--a-dashboard)
13. [The triad, with the base classes](#13-the-triad-with-the-base-classes)
14. [Custom components — a widget the library has no built-in for](#14-custom-components)

---

## 1. Mental model

Every resource follows the **same three-file shape**:

| File | Responsibility |
|------|----------------|
| **Model** (`extends SearchableModel`) | declares the **index table** via `table()`, and the index row Resource via `indexResource()`. Holds casts, scopes, translatable accessors. |
| **Repository** (`extends BaseRepository`) | builds the **form** (`getDynamicForm`) and the **show page** (`getDynamicShow`); owns `index/store/update/delete` and input normalisation. |
| **Controller** | thin HTTP glue — validates, calls the repository, wraps the result in `jsonResponse([...])`. |

Plus a **FormRequest** (validation) and an **index Resource** (the row shape used
by both the list and the export).

Everything is **declarative and fluent**. A builder object is created with a
static factory (`::make`, `::text`, …) and configured by chaining `->`. Calling
`toArray()` (automatic during JSON serialization) produces the frontend contract.

```
Model::table() ─────────────► DynamicTable  ──┐
Repo::getDynamicForm() ──────► DynamicForm   ──┼──► toArray() ──► JSON ──► frontend renders it
Repo::getDynamicShow() ──────► DynamicShow   ──┘
```

### Prefer the base classes

Since v1.10.0 the three builders have base classes that absorb the part of the
above that is identical in every resource — the create/edit ternaries, the title
switch, the button labels (`README.md` Part 5):

| Instead of | Subclass |
|---|---|
| `Repo::getDynamicForm(?Model)` | `ResourceForm` — implement `fields()` + `submitUrl()` |
| `Repo::getDynamicShow($id)` | `ResourceShow` — implement `title()` + `sections()` |
| `Model::table()`, when the shape depends on the caller | `ResourceTable` — implement `columns()` |

They emit **byte-identical JSON**, so this is not a second way to describe a
screen — it is the same description with the boilerplate factored out. The
sections below show both: the longhand first, because it is what the value objects
actually do, and §13 the same triad rewritten.

Keep `Model::table()` for a table the model genuinely owns and that every caller
sees the same way. Reach for the raw builders for a one-off with no create/edit
pair — a report, a settings screen.

---

## 2. The three states at a glance

| State | Screen | Built by | Returns |
|-------|--------|----------|---------|
| **Index** | list / table | `Model::table()` (+ `Model::prepareDBQuery`) | `DynamicTable` + a paginated Resource collection |
| **Form** | create / edit | `Repository::getDynamicForm(?$model)` | `DynamicForm` (or `TabbedForm`) |
| **Show** | detail | `Repository::getDynamicShow($id)` | `DynamicShow` |

The **controller endpoints** are always the same set:

```php
GET    members            → index          // paginated rows (Resource collection)
GET    members/table-data → indexTableData  // the DynamicTable (columns/filters)
GET    members/export     → export          // xlsx of the current filter
GET    members/form       → create          // empty DynamicForm
GET    members/{id}/form  → edit            // pre-filled DynamicForm
GET    members/{id}/show  → show            // DynamicShow
POST   members/create     → store
POST   members/{id}/edit  → update
DELETE members/{id}/destroy → destroy
```

---

## 3. State 1 — Index / list table

The list screen is **declared on the model**. The model extends `SearchableModel`,
implements `table()` (columns + filters + sort), and `indexResource()` (the row
shape). `SearchableModel::prepareDBQuery()` turns the request filters into a
paginated query for you.

### 3.1 Model

```php
use App\DynamicUI\Models\SearchableModel;
use App\DynamicUI\Models\Table\DynamicTable;
use App\DynamicUI\Models\Table\TableColumn;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Member extends SearchableModel
{
    use HasUuids;

    protected $table = 'about_members';

    protected $fillable = ['name', 'role_translations', 'photo', 'sort', 'is_published'];

    protected function casts(): array
    {
        return ['role_translations' => 'array', 'sort' => 'integer', 'is_published' => 'boolean'];
    }

    /** The index table: columns, presentation, default sort. */
    public static function table(string $guard = 'admin'): DynamicTable
    {
        return DynamicTable::make()
            // The NAME is the link to this row's show page (NUXT_INTEGRATION.md §3.3.2):
            // `->hasAction()` marks the cell as carrying a ColumnAction, and the Resource
            // below fills it. Use the FLUENT method, never TableColumn::actions() — that
            // one sets searchable/sortable false at construction and would cost the table
            // its name search and sort.
            ->add(TableColumn::text('name', trans('about::table.name'))
                ->image('photo_url')->hasAction())
            // a translatable column: search by the json key, DISPLAY the localized accessor
            ->add(TableColumn::text('role_translations', trans('about::table.role'))
                ->displayKey('role')->notSortable())
            // A RELATIONAL column: filters and sorts by the foreign key, but renders a
            // link to the BRANCH's show page. `search_key` stays branch_id so the filter
            // still works; `display_key` moves to the key carrying the action (§3.3.2).
            ->add(TableColumn::text('branch_id', trans('about::table.branch'))
                ->displayKey('branch')->hasAction())
            ->add(TableColumn::number('sort', trans('about::table.sort')))
            ->add(TableColumn::boolean('is_published', trans('about::table.published')))
            ->add(TableColumn::date('created_at', trans('about::table.created_at')))
            // The row actions column — edit / delete. No SHOW button: the name cell
            // above is the route to the detail page, so a button beside it would be a
            // second control to the same place.
            ->add(TableColumn::actions('actions', trans('about::table.actions')))
            ->defaultSort('sort', 'asc')
            ->exportUrl(route('admin.members.export')); // optional: enables the export button
    }

    /** The Resource used to render each index row (and the export). */
    public static function indexResource(): ?string
    {
        return IndexMemberResource::class;
    }
}
```

> **`search_key` vs `display_key`.** A column searches/sorts by its `search_key`
> (a real DB column) but renders the cell from `display_key` (defaults to the same
> key). For a translatable column, search by the json column
> (`role_translations`) and display the localized accessor (`->displayKey('role')`).

**Common column types** (all take `(search_key, label)`):

```php
TableColumn::text('title', 'Title')
TableColumn::number('price', 'Price')
TableColumn::boolean('is_active', 'Active')
TableColumn::date('created_at', 'Created')
TableColumn::badge('status', 'Status', BadgeColor::Green)->badgeColors(['paid' => 'green', 'due' => 'red'])
TableColumn::select('type', AllowedValuesSelectInput::static([...]), 'Type') // filterable dropdown
TableColumn::actions('actions', 'Actions')
```

Column modifiers: `->displayKey()`, `->image('photo_url')`, `->link($url)`,
`->notSortable()`, `->notSearchable()`, `->hideFromTable()`, `->searchMethods([...])`.

> **`->link()` is not how you give a row buttons.** It turns the cell's own **text**
> into a link to a related entity — the patient name in an appointments row linking to
> that patient — and it is also what a `toggle` cell POSTs to. A row's actions belong in
> an **actions column** (§3.2), which is the only cell shape the frontend renders as
> controls: icon, label, per-mode colour, and the `emitName` hook delete confirmation
> rides on. See `NUXT_INTEGRATION.md` §3.3.

### 3.2 Index Resource (the row shape + action buttons)

```php
use App\DynamicUI\Models\Table\ColumnAction;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Member */
class IndexMemberResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'           => $this->id,
            // The name cell holds ONE action, and a label with no icon renders as
            // clickable text rather than a button (§3.3.2). `iconName: null` is the
            // whole difference between a link and a button here.
            'name'         => [ColumnAction::showAction($this->id, 'member',
                                   label: $this->name, iconName: null)],
            // A RELATIONAL cell links to the related record's own show page. The column
            // keeps `search_key: 'branch_id'` so it still filters and sorts by the
            // foreign key; only `display_key` moves to the key holding the action.
            'branch'       => [ColumnAction::showAction($this->branch_id, 'branch',
                                   label: $this->branch?->name ?? '--', iconName: null)],
            'photo_url'    => $this->photo_url,   // read by the column's ->image('photo_url')
            'role'         => $this->role ?? '--', // read by the column's ->displayKey('role')
            'sort'         => $this->sort,
            'is_published' => (bool) $this->is_published,
            'created_at'   => $this->created_at,
            // the `actions` column reads this array of buttons — note there is no
            // showAction here; the name cell above already goes to the show page.
            'actions'      => [
                ColumnAction::editAction($this->id, 'member'),   // → nuxt_admin.member.edit
                // Anything the three helpers don't cover — `linkAction()` is the
                // general case. Same button, you just supply the route and the look.
                ColumnAction::linkAction(
                    link:            route('nuxt_admin.members.card', $this->id),
                    iconName:        LucideIcons::IdCard,
                    label:           __('Card'),
                    tailwindClasses: TailwindClasses::TextPrimary,
                ),
                ColumnAction::deleteAction($this->id, 'member', 'admin'), // emits deleteButtonClicked
            ],
        ];
    }
}
```

> Every table column reads its cell from the **Resource output** by `display_key`
> — so localized labels, relation fields and formatted values only need to exist
> on the resource, not the raw model. That is why `indexResource()` matters: the
> export reuses the exact same row shape.

### 3.3 Controller

```php
class MemberController extends Controller
{
    public function __construct(private readonly MemberRepository $repository) {}

    public function index()
    {
        $filters = request()->validate(Member::getFilterRequestRules());
        return $this->jsonResponse([
            'members' => IndexMemberResource::collection($this->repository->index($filters))->resource,
        ]);
    }

    public function indexTableData()
    {
        return $this->jsonResponse(['table_data' => Member::table()]);
    }

    public function export()
    {
        $filters = request()->validate(Member::getFilterRequestRules());
        return Member::exportTable(Member::query(), $filters, 'members.xlsx');
    }
}
```

### 3.4 Repository (the index query)

```php
class MemberRepository extends BaseRepository
{
    public function __construct() { parent::__construct(Member::class); }

    public function index($filters): LengthAwarePaginator
    {
        // prepareDBQuery applies the requested search/sort/paginate for you.
        return Member::prepareDBQuery(Member::query(), $filters);
        // Need constraints? Pass a scoped builder:
        //   Member::prepareDBQuery(Member::query()->where('is_published', true), $filters);
    }
}
```

That is the entire index state: **one `table()` on the model, one Resource, three
controller methods.** Filtering, sorting, pagination and export are handled by
`SearchableModel`.

---

## 4. State 2 — Create / edit form

Forms are built in the **repository** by `getDynamicForm(?$model = null)`. The
same method builds **create** (no model → empty inputs) and **edit** (a model →
inputs pre-filled with `->value(...)`). One method, both screens.

### 4.1 Repository — `getDynamicForm`

```php
use App\DynamicUI\enums\FormMethods;
use App\DynamicUI\Models\Form\DynamicForm;
use App\DynamicUI\Models\Form\Inputs\DynamicInput;

public function getDynamicForm(?Member $member = null): DynamicForm
{
    $languages = TranslationServices::getEnabledLanguagesKeys(); // ['en','ar',...]

    return DynamicForm::make(
        // where the form POSTs (create vs edit)
        submitLink: $member ? route('admin.members.edit', ['member' => $member->id])
                            : route('admin.members.create'),
        redirectTo: '/members', // frontend route to go to after success — or a
                                // RedirectOption[] to let the user pick (see below)
    )
        ->method(FormMethods::Post)
        ->title($member ? trans('about::form.edit_member') : trans('about::form.create_member'))
        ->actionButton($member ? trans('about::form.update') : trans('about::form.save'))

        // --- plain inputs -------------------------------------------------
        ->add(DynamicInput::text('name', trans('about::form.name'))->value($member?->name))
        ->add(DynamicInput::email('email', trans('about::form.email'))->optional()->value($member?->email))
        ->add(DynamicInput::number('sort', trans('about::form.sort'))->optional()->value($member?->sort ?? 0))
        ->add(DynamicInput::boolean('is_published', trans('about::form.published'))->value($member?->is_published ?? true))
        ->add(DynamicInput::file('photo', trans('about::form.photo'))->optional())

        // --- one input PER enabled language (translatable field) ----------
        // submits as role_translations[en], role_translations[ar], …
        ->addMany($languages->map(fn ($lang) => DynamicInput::text(
            "role_translations[$lang]", trans('about::form.role') . " ($lang)",
        )->optional()->value($member?->role_translations[$lang] ?? null)))

        // --- keyed sub-fields (a json column) -----------------------------
        // submits as links[linkedin], links[github], …
        ->add(DynamicInput::text('links[linkedin]', 'LinkedIn')->optional()->value($member?->links['linkedin'] ?? null))
        ->add(DynamicInput::text('links[github]', 'GitHub')->optional()->value($member?->links['github'] ?? null));
}
```

**Available inputs** — `DynamicInput::` factories: `text`, `textarea`,
`textEditor` (rich text), `email`, `number`, `date`, `dateTime`, `time`,
`boolean`, `color`, `file`, `hidden`. Modifiers: `->value()`, `->optional()` /
`->required(false)`, `->placeholder()`, `->colSpan(2)` (full width),
`->disabled()`, `->id()`.

### 4.2 Select inputs (dropdowns)

```php
use App\DynamicUI\Models\Form\Inputs\SelectInput;
use App\DynamicUI\Models\Form\SelectInputValue;

// static options
SelectInput::make('status', 'Status')
    ->staticOptions([
        new SelectInputValue('draft', 'Draft'),
        new SelectInputValue('published', 'Published'),
    ])
    ->value($model?->status);

// options fetched live from another endpoint (server-side search)
SelectInput::make('client_id', 'Client')
    ->fromTable(route('admin.clients.table-data'))
    ->value($project?->client_id);

// dependent select — reloads when another input changes
SelectInput::make('city_id', 'City')
    ->fromTable(route('admin.cities.table-data'))
    ->dependsOn('country_id', 'country'); // ?country=<value of country_id>

// multi-select (submits an array)
SelectInput::make('tag_ids', 'Tags')->multiple()->fromTable(route('admin.tags.table-data'));
```

### 4.3 Repeatable & nested containers

A `DynamicInputContainer` groups inputs; make it **repeatable** so the user can
add/remove whole rows (order items, gallery images, pricing tiers…).

```php
use App\DynamicUI\Models\Form\DynamicInputContainer;

// (a) repeatable rows built straight from fluent objects that carry ->value()
->add(DynamicInputContainer::repeatableRows(
    name: 'gallery',
    label: trans('product::form.gallery'),
    rows: collect($product?->gallery ?? [])
        ->map(fn ($path) => [DynamicInput::file('image', 'Image')->optional()->value($path)])
        ->all()
        ?: [[DynamicInput::file('image', 'Image')->optional()]], // one empty template row
))

// (b) repeatable rows + an auto per-language translation sub-section
->add(DynamicInputContainer::repeatableWithTranslations(
    name: 'values',
    label: 'Variety values',
    regularInputs: [DynamicInput::number('price', 'Price')],
    translationFieldName: 'value',   // → values[i][value_translations][en]
    existingData: $existing,
))
```

> **Field names are pre-bracketed** (`gallery[0][image]`,
> `values[0][value_translations][en]`), so submitting by name yields a clean
> nested array. A container may itself be **repeatable inside another repeatable**
> row — e.g. the product pricing tier's per-language **features list**
> (`pricing_tiers[i][features][en][j][value]`). See README → *repeatableRows* and
> NUXT_INTEGRATION §2.4.

### 4.4 Controller (create / edit / store / update)

```php
public function create()               // GET members/form
{ return $this->jsonResponse(['data' => $this->repository->getDynamicForm()]); }

public function edit($memberId)        // GET members/{id}/form
{
    $member = $this->repository->getModel($memberId);
    return $this->jsonResponse(['data' => $this->repository->getDynamicForm($member)]);
}

public function store(MemberRequest $request)     // POST members/create
{
    $member = $this->repository->store($request->validated());
    return $this->jsonResponse(['message' => trans('about::admin.created'), 'id' => $member->id]);
}

public function update($memberId, MemberRequest $request)  // POST members/{id}/edit
{
    $this->repository->update($memberId, $request->validated());
    return $this->jsonResponse(['message' => trans('about::admin.updated'), 'id' => $memberId]);
}
```

### 4.5 Repository (persisting + normalising input)

```php
public function store($data): Member  { return Member::create($this->prepareData($data)); }

public function update(string $id, mixed $data): Member
{
    $member = $this->getModel($id);
    $member->update($this->prepareData($data, $member));
    return $member;
}

/** Normalise submitted inputs before persisting (uploads, cleanup, casts). */
private function prepareData(array $data, ?Member $member = null): array
{
    // file upload: store a new file; keep the existing path if nothing new arrived
    if (array_key_exists('photo', $data)) {
        $photo = $data['photo'];
        if ($photo instanceof \Illuminate\Http\UploadedFile) {
            $data['photo'] = $photo->store(Member::PHOTO_PATH, 'public');
        } elseif (!is_string($photo) || $photo === '') {
            unset($data['photo']); // never wipe the current image
        }
    }
    return $data;
}
```

### 4.6 FormRequest

Hand-write the rules (the Member example), or derive them from the form with
`$this->repository->getDynamicForm()->validationRules()` where practical:

```php
class MemberRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'name'                => ['required', 'string', 'max:150'],
            'role_translations'   => ['nullable', 'array'],
            'role_translations.*' => ['nullable', 'string', 'max:150'],
            'links'               => ['nullable', 'array'],
            'links.*'             => ['nullable', 'url', 'max:255'],
            'sort'                => ['nullable', 'integer', 'min:0'],
            'is_published'        => ['nullable', 'boolean'],
            // validate the image only when a fresh file is uploaded (edit resubmits a path)
            'photo'               => ['nullable', $this->imageIfUploaded()],
        ];
    }
}
```

---

### Where the user lands after saving

`redirectTo` is normally one route. Hand it a list of **`RedirectOption`**s instead
and the frontend asks — the options as buttons, plus *"stay on this page"* — right
after the server confirms the save:

```php
use App\DynamicUI\Models\Form\RedirectOption;

return DynamicForm::make(
    submitLink: route('admin.invoices.create'),
    redirectTo: [
        RedirectOption::make(trans('invoices::form.back'),  '/invoices',        LucideIcons::List),
        RedirectOption::make(trans('invoices::form.again'), '/invoices/create', LucideIcons::Plus),
    ],
)
```

The schema is built **before** the save, though, so it can't name a route that
depends on the result. When the destination needs the new record, return a
`redirect_to` from the store/update endpoint instead — it overrides `redirectTo`
and takes the same two shapes:

```php
public function store(MemberRequest $request)
{
    $member = $this->repository->create($request->validated());

    return $this->jsonResponse([
        'message'     => trans('about::form.saved'),
        'id'          => $member->id,
        'redirect_to' => "/members/{$member->id}/show",   // or a RedirectOption[]
    ]);
}
```

---

## 5. State 2b — Tabbed form

When one screen needs **several forms** (e.g. project details + milestones +
payments), wrap each `DynamicForm` in a `FormTab` and collect them in a
`TabbedForm`. On **create** you usually expose only the first tab; the rest appear
once the record exists.

```php
use App\DynamicUI\Models\Form\TabbedForm;
use App\DynamicUI\Models\Form\FormTab;

public function getTabbedForm(?Project $project = null): TabbedForm
{
    $tabbed = TabbedForm::make(
        $project ? trans('project::form.edit') : trans('project::form.create'),
        icon: LucideIcons::FolderKanban,
    )->tab(FormTab::make('details', trans('project::form.tab_details'),
        $this->getDynamicForm($project), LucideIcons::FolderKanban));

    if ($project) {
        $tabbed
            ->tab(FormTab::make('milestones', trans('project::form.tab_milestones'),
                $this->getMilestonesForm($project), LucideIcons::ListChecks, $project->milestones_count))
            ->tab(FormTab::make('payments', trans('project::form.tab_payments'),
                $this->getPaymentsForm($project), LucideIcons::BadgeDollarSign, $project->payments_count));
    }

    return $tabbed;
}
```

Each `FormTab` carries its **own** `submitLink`/`formMethod`, so tabs POST
independently. The frontend detects a tabbed form by the presence of `data.tabs`.

Two things ride on that structure:

- **One button saves them all.** By default the frontend renders a **Save all**
  button above the tabs: it submits each tab in turn, ticks the ones that landed,
  crosses the ones that didn't, opens the first failure, and on a second click
  re-sends only what's still missing. Call `->saveAll(false)` on the `TabbedForm`
  to hide it when tabs must be saved deliberately one at a time.
- **The tab keys are the URL hash.** `…/projects/7/edit#milestones` opens the
  milestones tab. Use the **same keys** as the matching `ShowTab`s and the show
  page's Edit action lands the user on the tab they were already reading.

---

## 6. State 3 — Detail / show page

The detail screen is built in the repository by `getDynamicShow($id)`. A
`DynamicShow` has a header (title/subtitle/icon), header **actions**, and one or
more **sections** (or **tabs** of sections).

### 6.1 Sections

| Section | Use for | Holds |
|---------|---------|-------|
| `KeyValueSection` | a grid of label/value fields | `ShowField`s |
| `ListSection` | a list of cards (addresses, links) | `ListItem`s (each holds `ShowField`s) |
| `TableSection` | an inline table (line items, history) | `columns()` + `rows()` |

Every icon on the page — header, tab, action, section, list item, field — takes a
`LucideIcons` case **or an image URL**, so a record with its own artwork shows it
instead of a generic glyph:

```php
DynamicShow::make($brand->name, trans('brand::show.brand'), $brand->logo_url)
    ->tab(ShowTab::make('overview', trans('brand::show.overview'), LucideIcons::Info));
```

An absolute `http(s)` URL, a `data:image/…`, or a same-origin `/path` renders as an
`<img>`; anything else is looked up as a Lucide name.

### 6.2 Repository — `getDynamicShow`

```php
use App\DynamicUI\Models\Show\DynamicShow;
use App\DynamicUI\Models\Show\Sections\KeyValueSection;
use App\DynamicUI\Models\Show\Sections\TableSection;
use App\DynamicUI\Models\Show\ShowAction;
use App\DynamicUI\Models\Show\ShowField;
use App\DynamicUI\enums\LucideIcons;
use App\DynamicUI\enums\TailwindClasses;
use App\DynamicUI\Models\Table\ColumnAction;

public function getDynamicShow($id): DynamicShow
{
    $member = $this->getModel($id);

    return DynamicShow::make($member->name, $member->role, LucideIcons::UserRound)
        // header actions
        ->action(ShowAction::link(trans('common.edit'),
            route('nuxt_admin.members.edit', $member->id), LucideIcons::Pen))
        ->action(ShowAction::emit(trans('about::show.delete'),
            ColumnAction::deleteButtonClickedEventName, LucideIcons::Trash2, TailwindClasses::TextDanger))

        // a key/value section
        ->section(
            KeyValueSection::make(trans('about::show.details'), LucideIcons::UserRound)
                ->add(ShowField::image(trans('about::show.photo'), $member->photo_url)->colSpan(2))
                ->add(ShowField::text(trans('about::show.name'), $member->name)->icon(LucideIcons::User))
                ->add(ShowField::email(trans('about::show.email'), $member->email)->icon(LucideIcons::Mail))
                // A relational field links to the related record's own show page, the
                // same rule the table's relational cell follows (§3.3.3). Send the
                // related record's NAME as the value and its show route as the href.
                ->add(ShowField::link(trans('about::show.branch'), $member->branch?->name,
                    route('nuxt_admin.branches.show', $member->branch_id))->icon(LucideIcons::Building))
                ->add(ShowField::boolean(trans('about::show.published'), $member->is_published))
                ->add(ShowField::dateTime(trans('about::show.created_at'), $member->created_at))
                ->add(ShowField::html(trans('about::show.description'), $member->description)->colSpan(2))
        )

        // an inline table section
        ->section(
            TableSection::make(trans('project::show.payments'), LucideIcons::BadgeDollarSign, emptyText: '—')
                ->columns(['Date', 'Amount', 'Method'])
                ->rows($member->payments->map(fn ($p) => [$p->paid_at, $p->amount, $p->method])->all())
        );
}
```

### 6.3 Show fields

`ShowField::` factories: `text`, `number`, `money($label,$value,$currency)`,
`boolean`, `date`, `dateTime`, `email`, `phone`, `image`, `color`, `tags($label,
$array)`, `html`, `link($label,$value,$href)`, `map($label,$lat,$lng)`,
`badge($label,$value,$color)`. Modifiers: `->icon()`, `->colSpan(2)`,
`->currency()`, `->badgeColor()`, `->href()`.

### 6.4 Tabbed show (optional)

For a large record, group sections into tabs:

```php
DynamicShow::make($project->reference, $project->title, LucideIcons::FolderKanban)
    ->tab(ShowTab::make('overview', 'Overview', LucideIcons::Info)
        ->add(KeyValueSection::make('Details')->add(ShowField::text('Title', $project->title))))
    ->tab(ShowTab::make('payments', 'Payments', LucideIcons::BadgeDollarSign, $project->payments_count)
        ->add(TableSection::make('History')->columns(['Date','Amount'])->rows($rows)));
```

### 6.5 Controller

```php
public function show($memberId)  // GET members/{id}/show
{ return $this->jsonResponse(['show' => $this->repository->getDynamicShow($memberId)]); }
```

---

## 7. The complete triad, end to end

A minimal but complete resource — all the files, in order. This is the whole
About/Member module condensed; copy it and rename to scaffold a new resource.

<details>
<summary><b>Model</b> — <code>Models/Member.php</code></summary>

```php
class Member extends SearchableModel
{
    use HasUuids;
    protected $table = 'about_members';
    protected $fillable = ['name', 'role_translations', 'photo', 'links', 'sort', 'is_published'];
    protected function casts(): array
    { return ['role_translations' => 'array', 'links' => 'array', 'sort' => 'integer', 'is_published' => 'boolean']; }

    public function scopePublished($q) { return $q->where('is_published', true); }
    public function getRoleAttribute(): ?string { return $this->localize($this->role_translations); }
    public function getPhotoUrlAttribute(): ?string { return file_url($this->photo); }

    public static function table(string $guard = 'admin'): DynamicTable
    {
        return DynamicTable::make()
            ->add(TableColumn::text('name', trans('about::table.name'))->image('photo_url'))
            ->add(TableColumn::number('sort', trans('about::table.sort')))
            ->add(TableColumn::boolean('is_published', trans('about::table.published')))
            ->add(TableColumn::actions('actions', trans('about::table.actions')))
            ->defaultSort('sort', 'asc');
    }

    public static function indexResource(): ?string { return IndexMemberResource::class; }
}
```
</details>

<details>
<summary><b>Repository</b> — <code>Repositories/Admin/MemberRepository.php</code></summary>

```php
class MemberRepository extends BaseRepository
{
    public function __construct() { parent::__construct(Member::class); }

    public function index($filters): LengthAwarePaginator { return Member::prepareDBQuery(Member::query(), $filters); }
    public function store($data): Member { return Member::create($this->prepareData($data)); }
    public function update(string $id, mixed $data): Member
    { $m = $this->getModel($id); $m->update($this->prepareData($data, $m)); return $m; }
    public function delete(string $id): bool { return (bool) $this->getModel($id)->delete(); }

    public function getDynamicForm(?Member $member = null): DynamicForm { /* §4.1 */ }
    public function getDynamicShow($id): DynamicShow { /* §6.2 */ }
    private function prepareData(array $data, ?Member $member = null): array { /* §4.5 */ }
}
```
</details>

<details>
<summary><b>Controller</b> — <code>Http/Controllers/Admin/MemberController.php</code></summary>

```php
class MemberController extends Controller
{
    public function __construct(private readonly MemberRepository $repository) {}

    public function index()          { $f = request()->validate(Member::getFilterRequestRules());
        return $this->jsonResponse(['members' => IndexMemberResource::collection($this->repository->index($f))->resource]); }
    public function indexTableData() { return $this->jsonResponse(['table_data' => Member::table()]); }
    public function export()         { $f = request()->validate(Member::getFilterRequestRules());
        return Member::exportTable(Member::query(), $f, 'members.xlsx'); }
    public function create()         { return $this->jsonResponse(['data' => $this->repository->getDynamicForm()]); }
    public function edit($id)        { return $this->jsonResponse(['data' => $this->repository->getDynamicForm($this->repository->getModel($id))]); }
    public function show($id)        { return $this->jsonResponse(['show' => $this->repository->getDynamicShow($id)]); }
    public function store(MemberRequest $r)      { $m = $this->repository->store($r->validated());
        return $this->jsonResponse(['message' => trans('about::admin.created'), 'id' => $m->id]); }
    public function update($id, MemberRequest $r){ $this->repository->update($id, $r->validated());
        return $this->jsonResponse(['message' => trans('about::admin.updated'), 'id' => $id]); }
    public function destroy($id)     { $this->repository->delete($id);
        return $this->jsonResponse(['message' => trans('about::admin.deleted'), 'id' => $id]); }
}
```
</details>

<details>
<summary><b>Routes</b> — <code>routes/admin_api.php</code></summary>

```php
Route::group(['middleware' => 'auth:admins-api', 'prefix' => 'members'], function () {
    Route::get('/', [MemberController::class, 'index'])->name('members.index');
    Route::get('table-data', [MemberController::class, 'indexTableData'])->name('members.table-data');
    Route::get('export', [MemberController::class, 'export'])->name('members.export');
    Route::get('form', [MemberController::class, 'create'])->name('members.form');
    Route::get('{member}/form', [MemberController::class, 'edit'])->name('members.edit-form');
    Route::get('{member}/show', [MemberController::class, 'show'])->name('members.show');
    Route::post('create', [MemberController::class, 'store'])->name('members.create');
    Route::post('{member}/edit', [MemberController::class, 'update'])->name('members.edit');
    Route::delete('{member}/destroy', [MemberController::class, 'destroy'])->name('members.destroy');
});
```
> The `admin.` name prefix (making `admin.members.edit`) is added by the module's
> RouteServiceProvider. Route names in **`admin.*`** target the API (form submit
> URLs); **`nuxt_admin.*`** target the frontend pages (navigation links).
</details>

---

## 8. Reference tables

### 8.1 Form input factories — `DynamicInput::`

| Factory | Frontend type | Notes |
|---------|---------------|-------|
| `text` / `textarea` / `textEditor` | `text` / `textAria` / `textEditor` | plain / multiline / rich text |
| `email` `number` `date` `dateTime` `time` | matching widgets | typed inputs |
| `boolean` | `boolean` | toggle |
| `color` | `color` | colour picker |
| `file` | `file` | value on edit = current file URL |
| `hidden` | `hidden` | non-visible value |

Modifiers: `->value()` `->required(bool)` `->optional()` `->placeholder()`
`->colSpan(int)` `->disabled()` `->id()` `->type(DynamicInputTypes)`.

`SelectInput`: `->staticOptions([SelectInputValue,…])` `->fromTable($url,$opts)`
`->options(AllowedValuesSelectInput)` `->dependsOn($inputId,$param)` `->multiple()`.

`OrderableListInput`: `->fromModels($models, label:, description:, image:)` /
`->items([...])` — a drag-sortable list that submits `[{id, index}]` (§8.5).

### 8.1b Page backdrops — `->background()`

Three page-level builders take an optional backdrop: `DynamicForm`, `TabbedForm`
and `DynamicShow`.

```php
DynamicForm::make($submitLink, '/invoices')
    ->background('#0f172a')                    // hex colour

TabbedForm::make($patient->name)
    ->background($clinic->brand_color)         // whatever the tenant configured

DynamicShow::make($tenant->name)
    ->background($tenant->cover_url)           // an image, cover-fitted + centred
```

| Value | Result |
|-------|--------|
| `#0f172a`, `#fff` | background colour |
| `https://cdn…/bg.jpg`, `/img/bg.png`, `data:image/png;base64,…` | background image |
| anything else (incl. `//host/x.png`, `javascript:…`) | **ignored** — default surface |

The frontend validates the value before it reaches a `style` attribute rather than
interpolating it, so a bad value degrades to the default rather than injecting CSS.
Pass `null`, or don't call it, and the key is absent from the payload entirely.

### 8.2 Table columns — `TableColumn::`

`text` `number` `boolean` `date` `select($k,$allowed,$label)`
`badge($k,$label,$color)` `toggle($k,$label,$link)` `rating($k,$label,$max)`
`imageCell($k,$label,$imageKey)` `actions()`. Modifiers: `->displayName()`
`->displayKey()` `->image($k)` `->link($url)` `->badgeColors($map)` `->editable()`
`->notSortable()` `->notSearchable()` `->hideFromTable()` `->searchMethods([])`.

> `imageCell($k)` makes the **cell itself** a picture (and, with `->editable()`, an
> upload target). `->image($k)` is the other one: a thumbnail *beside* a text cell.
> Reaching for `->image()` when you wanted the first is why an "image column" so often
> turns out not to be editable.

Cards slots (§8.6): `->cardTitle()` `->cardSubtitle()` `->cardImage()` `->cardBadge()`
`->cardBody()` `->cardFooter()` `->hideFromCard()`.

Row actions — `ColumnAction::` `showAction($id,$name)` `editAction($id,$name)`
`deleteAction($id,$name,$domain)` `linkAction()` `generateActions($id,$name,$del,$edit,$view)`.

### 8.3 Show fields — `ShowField::`

`text` `number` `money($l,$v,$currency)` `boolean` `date` `dateTime` `email`
`phone` `image` `color` `tags($l,$array)` `html` `link($l,$v,$href)`
`map($l,$lat,$lng)` `badge($l,$v,$color)`. Modifiers: `->icon()` `->colSpan()`
`->currency()` `->badgeColor()` `->href()`.

### 8.4 Enums

| Enum | Cases |
|------|-------|
| `FormMethods` | `Get` `Post` `Put` `Delete` |
| `ShowFieldType` | text, number, money, boolean, date, datetime, badge, link, image, email, phone, color, tags, html, map |
| `BadgeColor` | gray, red, orange, amber, yellow, lime, green, emerald, teal, cyan, blue, indigo, violet, purple, pink, rose |
| `TailwindClasses` | `TextPrimary` `TextSuccess` `TextDanger` `TextWarning` … (semantic text/fill colours) |
| `CardSlot` | `Title` `Subtitle` `Image` `Badge` `Body` `Footer` `Hidden` |
| `LucideIcons` | 1500+ Lucide icon cases (e.g. `LucideIcons::UserRound`) |

### 8.5 Recipe — a drag-sortable list (`OrderableListInput`)

The user arranges rows; the field submits the **order**, as `[{id, index}]`.

```php
// Repository — build the form
public function getReorderForm(): DynamicForm
{
    return DynamicForm::make(
            submitLink: route('admin.categories.reorder'),
            redirectTo: '/categories',
        )
        ->title(__('Category order'))
        ->add(
            OrderableListInput::make('order', __('Drag to reorder'))
                ->fromModels(
                    Category::orderBy('position')->withCount('products')->get(),
                    label: 'name',
                    description: 'products_count',
                ),
        );
}

// FormRequest — rules come straight from the form (one source of truth)
public function rules(): array
{
    return app(CategoryRepository::class)->getReorderForm()->validationRules();
}

// Controller — persisting is a loop
public function reorder(ReorderCategoryRequest $request)
{
    foreach ($request->validated()['order'] as $row) {
        Category::whereKey($row['id'])->update(['position' => $row['index']]);
    }

    return $this->jsonResponse(['message' => __('Saved')]);
}
```

The rules the form derives are `order` → `array`, `order.*.id` → `Rule::in(<the ids it
offered>)`, `order.*.index` → `integer|min:0`. That `Rule::in` is the point: without it a
client could post any id at all and the loop above would write a position onto a row it
was never allowed to touch.

### 8.6 Recipe — the same table, as cards

No second schema, no second endpoint, no second controller method. Annotate the columns
you already have and flip one flag:

```php
public static function table(string $guard = 'admin'): DynamicTable
{
    return DynamicTable::make()
        ->add(TableColumn::text('name')->cardTitle()->link('/products/:id'))
        ->add(TableColumn::text('sku')->cardSubtitle())
        ->add(TableColumn::text('image_url')->image('image_url')->cardImage())
        ->add(TableColumn::badge('status')->badgeColors([
            'active' => BadgeColor::Green, 'draft' => BadgeColor::Gray,
        ])->cardBadge())
        ->add(TableColumn::number('price')->cardBody())
        ->add(TableColumn::number('stock'))                      // un-slotted ⇒ card body
        ->add(TableColumn::date('created_at')->hideFromCard())   // table only
        ->add(TableColumn::actions('actions'))                   // ⇒ card footer
        ->enableCards()
        ->exportUrl(route('admin.products.export'));
}
```

Filters, sorting, pagination, export and row actions keep working, because the cards read
the same `table_data` and the same rows. The frontend just swaps `<BaseTable>` for
`<DynamicCardGrid>`.

### 8.7 Recipe — a category tree (nested, drag-to-reorder)

The rows stay **flat**. `parent_id` is the only requirement; the frontend nests them.

```php
// Model
class Category extends SearchableModel
{
    public static function table(string $guard = 'admin'): DynamicTable { /* … as usual … */ }

    // Concrete on the base class (returns null) — only hierarchical models override it.
    public static function tree(string $guard = 'admin'): ?DynamicTree
    {
        return DynamicTree::make()
            ->add(TableColumn::text('name'))
            ->add(TableColumn::badge('status')->badgeColors([
                'active' => BadgeColor::Green, 'hidden' => BadgeColor::Gray,
            ]))
            ->add(TableColumn::actions('actions'))    // delete is handled by the library
            ->parentKey('parent_id')
            ->expandDepth(1)                          // -1 to open everything
            ->searchable()
            ->reorderable(route('admin.categories.move'), 'position');
    }
}
```

```php
// Routes
Route::get('categories/tree-data', [CategoryController::class, 'indexTreeData']);
Route::post('categories/move',     [CategoryController::class, 'move']);

// Controller
public function indexTreeData()
{
    return $this->jsonResponse(['tree_data' => Category::tree()]);
}

public function index()   // the SAME index the table uses — just unpaginated for a tree
{
    $filters = request()->validate(Category::getTreeFilterRequestRules());
    $rows = Category::prepareTreeQuery(Category::withCount('products'), $filters);

    return $this->jsonResponse(['categories' => IndexCategoryResource::collection($rows)->resource]);
}

public function move()
{
    Category::moveTreeNode(request()->validate(Category::getTreeMoveRequestRules()));

    return $this->jsonResponse(['message' => __('Moved')]);
}
```

The `IndexCategoryResource` **must expose `parent_id`** (and `position`, if reorderable)
— that is the only thing that makes the flat list nestable:

```php
public function toArray($request): array
{
    return [
        'id'        => $this->id,
        'parent_id' => $this->parent_id,   // ← the tree is built from this
        'position'  => $this->position,
        'name'      => $this->name,
        'status'    => $this->status,
        'actions'   => ColumnAction::generateActions($this->id, 'category'),
    ];
}
```

Serve it **unpaginated** (`prepareTreeQuery` does). A paginated tree silently re-roots
every child whose parent landed on another page, so the hierarchy it draws is a lie.

`moveTreeNode()` applies the `{id, parent_id, position}` the tree POSTs: it re-parents the
node and rewrites its new siblings' positions in a transaction, and rejects (`422`) a move
that would put a node inside its own subtree — which would detach that branch from every
root and make the whole subtree disappear.

### 8.8 Recipe — the app shell (sidebar on the session request)

The sidebar gets **no endpoint of its own.** It ships on the request that establishes
the session — the profile / `check-login-status` call the frontend already makes on
boot — alongside the user (`NUXT_INTEGRATION.md` §9.6).

Why: the nav **is** the permission set. Which sections a user may reach is decided by
the same check that decided they are signed in at all, so two endpoints can disagree,
and the window where they do is a sidebar advertising a section the API will refuse. It
also costs a second waterfall before the shell can paint, and leaves a path where a
stale nav outlives the session. A `401` takes the nav with it.

**Service** — the nav is per-user logic reused by more than one caller, so it belongs
here and not in the controller:

```php
namespace App\Services;

use AriyaTech\DynamicUI\Models\Sidebar\DynamicSidebar;
use AriyaTech\DynamicUI\Models\Sidebar\SidebarItem;
use AriyaTech\DynamicUI\enums\LucideIcons;
use App\Models\User;

class SidebarService
{
    /** The nav this user may actually reach — gated by the same abilities the API is. */
    public function forUser(User $user) : DynamicSidebar
    {
        $sidebar = DynamicSidebar::make(config('app.name'), '/admin')
            ->logo('/images/logo.png')
            ->variant('panel')
            ->item(
                SidebarItem::make('/admin', __('Dashboard'), LucideIcons::LayoutDashboard)->exact()
            );

        if ($user->can('viewAny', Member::class))
        {
            $sidebar->item(
                SidebarItem::make('', __('Members'), LucideIcons::Users)->children(
                    SidebarItem::make('/admin/members', __('All members'), LucideIcons::Users),
                    SidebarItem::make('/admin/members/create', __('New member'), LucideIcons::UserPlus),
                )
            );
        }

        // Badges ride along on the same payload — no third request for a count, and a
        // group with no badge of its own sums its children's on the frontend (§9.3).
        if ($user->can('viewAny', Order::class))
        {
            $sidebar->item(
                SidebarItem::make('/admin/orders', __('Orders'), LucideIcons::ShoppingCart)
                    ->badge(Order::pending()->count())
            );
        }

        return $sidebar;
    }
}
```

**Controller** — injects, delegates, returns. No nav building in here:

```php
class ProfileController extends Controller
{
    public function __construct(private readonly SidebarService $sidebar) {}

    /** GET /api/profile — the frontend's session request (§9.6). */
    public function __invoke(Request $request)
    {
        $user = $request->user();

        return $this->jsonResponse([
            'user'    => new ProfileResource($user),
            'sidebar' => $this->sidebar->forUser($user),
        ]);
    }
}
```

The frontend reads exactly this shape — see `app/layouts/dynamic-panel.vue` in the Nuxt
layer, which fetches `/api/profile` once and feeds both halves to `<DuiSidebar>`:

```jsonc
{
  "user":    { "id": 9, "name": "Dr. Sara", "email": "…", "avatar": "/storage/…" },
  "sidebar": { "brandName": "…", "home": "/admin", "variant": "panel", "nav": [ … ] }
}
```

A signed-out answer is a `401`, or `user: null` — either way the nav goes with it.

---

### 8.9 Recipe — the platform endpoint (branding)

The platform's name, icon, favicon and brand colours, from one **public** endpoint
(`NUXT_INTEGRATION.md` §11). Unauthenticated and cacheable on purpose: the login screen
has to be branded before a session exists, and branding is per-tenant where the session
(§8.8) is per-user.

**Service** — reads the tenant's settings row; reused by anything else that needs the
brand (a mail theme, a PDF header), which is why it is not in the controller:

```php
namespace App\Services;

use AriyaTech\DynamicUI\Models\Platform\DynamicPlatform;
use AriyaTech\DynamicUI\Models\Platform\DynamicTheme;

class PlatformService
{
    public function current() : DynamicPlatform
    {
        $settings = Setting::forCurrentTenant();

        return DynamicPlatform::make($settings->platform_name ?: config('app.name'))
            ->icon(file_url($settings->logo))
            ->favicon(file_url($settings->favicon))
            ->theme(
                DynamicTheme::make($settings->brand_color)          // '#f04888'
                    ->light($settings->brand_color_light)           // null is fine
                    ->deep($settings->brand_color_dark)
            );
    }
}
```

**Controller** — public route, and cache it; nothing here is per-user:

```php
class PlatformController extends Controller
{
    public function __construct(private readonly PlatformService $platform) {}

    /** GET /api/platform — the frontend's `dynamicUi.platformUrl`. Public. */
    public function __invoke()
    {
        return $this->jsonResponse(['platform' => $this->platform->current()])
            ->header('Cache-Control', 'public, max-age=300');
    }
}
```

```php
// routes/api.php — OUTSIDE the auth middleware.
Route::get('platform', PlatformController::class)->name('api.platform');
```

**Leave a shade unset rather than sending an empty string.** The frontend emits a CSS
declaration only for a shade that arrived, so an absent one falls through to the
stylesheet's built-in palette — while `--dui-primary: ;` would resolve to `unset` and
theme nothing. `DynamicTheme::toArray()` filters on `!== null`, so passing `null` (as
`->light()` does above when the column is empty) omits the key correctly; passing `''`
would not.

`deep()` is the darker **shade**; `dark()` takes a whole `DynamicTheme` for dark **mode**,
and is only needed when dark mode should differ from the light brand — the stylesheet
already chains dark → light → fallback on its own.

---

## 9. Using DynamicUI as a package in another project

DynamicUI is a self-contained set of builder objects under
`App\DynamicUI\*`. To reuse it, publish the `app/DynamicUI` tree (ideally under a
package namespace, e.g. `AriyaTech\DynamicUI`) and wire these small host hooks:

**Bring with the package** (no external deps):
- `Models/Form/*`, `Models/Table/*`, `Models/Show/*`, `Models/SearchableModel.php`
- `enums/*`, `Concerns/SerializesToJson.php`, `Support/TableExcelExport.php`

**Provide in the host app** (the seams DynamicUI expects):

| Seam | What the toolkit needs | Reference here |
|------|------------------------|----------------|
| `BaseRepository` | `getModel($id)` + CRUD skeleton your repositories extend | `app/Repository/BaseRepository.php` |
| Controller base | a `jsonResponse(array)` helper | `App\Http\Controllers\Controller` |
| Translations | `getEnabledLanguagesKeys()` / `getDefaultLanguageKey()` for per-language fields | `App\Services\TranslationServices` |
| `file_url()` | resolve a stored path → public URL (for images/files) | global helper |
| Excel export | `maatwebsite/excel` (only if you use `exportTable`) | `Support/TableExcelExport.php` |

**Frontend.** The package only produces JSON; the renderer is separate. Any
frontend that follows [`NUXT_INTEGRATION.md`](NUXT_INTEGRATION.md) can consume it.
That contract is the package's public interface — keep it and the builders in sync
(a builder change that alters the emitted JSON must update `NUXT_INTEGRATION.md`).

**Checklist to add a new resource in a host project:**

1. `Model extends SearchableModel` → implement `table()` + `indexResource()`.
2. `Resource` → the row shape + `ColumnAction` buttons.
3. `Repository extends BaseRepository` → `index/store/update/delete` +
   `getDynamicForm()` + `getDynamicShow()`.
4. `FormRequest` → validation.
5. `Controller` → the 9 endpoints from §2.
6. Routes → mount the endpoints; expose `admin.*` (API) names.
7. If the resource needs a nav entry, add it in `SidebarService` (§8.8) — gated by the
   same ability its policy uses, so the nav can't advertise what the API refuses.

---

## 10. State 4 — One route for every screen (`DynamicPage`)

Sections 3–6 each build one of the three states. This one sits above all of them: it
lets the **backend decide which state a URL is**.

The frontend registers a single catch-all route. Any URL no page file claims is sent
here; whatever you answer with is what renders.

```
GET /api/dynamic-page?path=/members/42   →  { "page": { "type": "show", "schema": {…} } }
GET /api/dynamic-page?path=/nope         →  404 { "page": null }
```

The payoff: **adding a screen stops touching the frontend.** No new `.vue` file, no
redeploy — you add a resolver pattern and the URL starts working.

### The page class

```php
use AriyaTech\DynamicUI\Models\Page\DynamicPage;
use AriyaTech\DynamicUI\enums\LucideIcons;

class MemberPages
{
    public function __construct(private MemberRepository $members) {}

    // /members  → the index table (State 1)
    public function index(Request $request): DynamicPage
    {
        return DynamicPage::table(
                Member::table(),                 // exactly what indexTableData returns
                route('admin.members.index'),    // exactly what index returns
                'members',
            )
            ->title(__('member::member.members'))
            ->icon(LucideIcons::Users);
    }

    // /members/create → the empty form (State 2)
    public function create(Request $request): DynamicPage
    {
        return DynamicPage::form($this->members->getDynamicForm());
    }

    // /members/{id}/edit → the pre-filled form (State 2)
    public function edit(string $id, Request $request): ?DynamicPage
    {
        $member = Member::find($id);

        return $member ? DynamicPage::form($this->members->getDynamicForm($member)) : null;
    }

    // /members/{id} → the detail page (State 3)
    public function show(string $id, Request $request): ?DynamicPage
    {
        return Member::find($id)
            ? DynamicPage::show($this->members->getDynamicShow($id))
            : null;
    }
}
```

Every call reuses the builder you already wrote. `DynamicPage` adds no new schema —
it only says *which* of your existing three a URL resolves to, and carries it.

### Registering the patterns

```php
// config/dynamic-ui.php
'pages' => [
    'enabled'    => true,
    'route'      => '/api/dynamic-page',
    'middleware' => ['api', 'auth:sanctum'],

    'resolvers' => [
        'members'           => [MemberPages::class, 'index'],
        'members/create'    => [MemberPages::class, 'create'],   // BEFORE members/{id}
        'members/{id}'      => [MemberPages::class, 'show'],
        'members/{id}/edit' => [MemberPages::class, 'edit'],
    ],
],
```

| Rule | Why |
|------|-----|
| Declaration order, first hit wins | `members/create` must sit above `members/{id}`, or `"create"` is captured as an id |
| `{placeholder}` = one segment | so `members/{id}` doesn't swallow `members/9/edit` |
| Return `null` for a missing record | the frontend 404s; an empty page would render as a blank screen |

### How it maps to the endpoints you already have

| URL the user visits | Resolver returns            | Frontend renders    | Data still comes from |
|---------------------|-----------------------------|---------------------|-----------------------|
| `/members`          | `::table(…, $indexUrl)`     | the table           | `GET members`         |
| `/members/create`   | `::form($form)`             | the form            | (inline in the page)  |
| `/members/42`       | `::show($show)`             | the detail page     | (inline in the page)  |
| `/members/42/edit`  | `::form($form)`             | the pre-filled form | (inline in the page)  |

A form or a show page ships its schema **inline**, so those cost one request instead
of two. A table ships its schema inline and fetches rows from `dataUrl`, because rows
change with every filter, sort and page.

Full contract: [`NUXT_INTEGRATION.md` §10](NUXT_INTEGRATION.md). Narrative version:
README **Part 4**.

---

## 11. Two worked dynamic-page examples

§10 covered the shape. These are two complete, copyable setups at opposite ends of
the feature: the first is the everyday case driven entirely from config, the second
is one app serving two domains with a resolver of its own.

---

### Example A — an admin resource, end to end

**The goal.** `/products`, `/products/create`, `/products/42` and `/products/42/edit`
all work, and the frontend has no page file for any of them.

Everything below reuses builders you already wrote — `Product::table()`,
`ProductRepository::getDynamicForm()`, `getDynamicShow()`. A dynamic page adds no new
schema; it only says which of them a URL resolves to.

<details open>
<summary><b>1. The pages class</b> — <code>Pages/ProductPages.php</code></summary>

```php
namespace App\Pages;

use AriyaTech\DynamicUI\Models\Page\DynamicPage;
use AriyaTech\DynamicUI\enums\LucideIcons;
use App\Models\Product;
use App\Repositories\ProductRepository;
use Illuminate\Http\Request;

class ProductPages
{
    public function __construct(private ProductRepository $products) {}

    /** GET /products — the index table. */
    public function index(Request $request): DynamicPage
    {
        return DynamicPage::table(
                Product::table(),                    // the SAME schema indexTableData sends
                route('admin.products.index'),       // index → the ROWS
                'products',                          // the key they sit under
            )
            ->title(trans('product::product.products'))
            ->description(trans('product::product.catalogue'))
            ->icon(LucideIcons::Package)
            ->layout('admin');
    }

    /** GET /products/create — the empty form. */
    public function create(Request $request): DynamicPage
    {
        return DynamicPage::form($this->products->getDynamicForm())
            ->layout('admin');
    }

    /** GET /products/{id} — the detail page. */
    public function show(string $id, Request $request): ?DynamicPage
    {
        // null ⇒ the frontend renders its own 404. Never hand back an empty page for
        // a missing record — the user would get a blank screen instead of "not found".
        if (! Product::whereKey($id)->exists())
        {
            return null;
        }

        // No ->title() here: a show page renders its heading from its own schema, so
        // setting one would draw a second, blank header above it.
        return DynamicPage::show($this->products->getDynamicShow($id))
            ->layout('admin');
    }

    /** GET /products/{id}/edit — the pre-filled form. */
    public function edit(string $id, Request $request): ?DynamicPage
    {
        $product = Product::find($id);

        return $product
            ? DynamicPage::form($this->products->getDynamicForm($product))->layout('admin')
            : null;
    }
}
```
</details>

<details>
<summary><b>2. The config</b> — <code>config/dynamic-ui.php</code></summary>

```php
'pages' => [
    'enabled'    => true,
    'route'      => '/api/dynamic-page',
    'middleware' => ['api', 'auth:sanctum'],   // no more public than the pages it describes

    'resolvers' => [
        'products'           => [ProductPages::class, 'index'],
        'products/create'    => [ProductPages::class, 'create'],   // ← BEFORE products/{id}
        'products/{id}'      => [ProductPages::class, 'show'],
        'products/{id}/edit' => [ProductPages::class, 'edit'],
    ],
],
```

**Order matters.** Patterns match top-down, first hit wins. `products/create` must sit
above `products/{id}`, or the literal `"create"` is captured as an id and the user gets
"product create not found".
</details>

<details>
<summary><b>3. The frontend</b> — <code>nuxt.config.ts</code></summary>

```ts
export default defineNuxtConfig({
  extends: ['@ariyatech/dynamic-ui/nuxt'],

  dynamicUi: {
    // `layout` is the FALLBACK only — each page above sends its own.
    dynamicPage: { enabled: true, layout: 'admin' },
  },

  runtimeConfig: {
    public: {
      dynamicUi: { pageResolveUrl: '/api/dynamic-page' },   // must match `route` above
    },
  },
})
```

That is the entire frontend change. No page files, no components, no route table.
</details>

**What you get:**

| URL | Resolver returns | Renders | Rows from |
|-----|------------------|---------|-----------|
| `/products` | `::table(…, $indexUrl)` | the table, with filters/sort/paging/export | `GET admin/products` |
| `/products/create` | `::form($form)` | the create form | inline |
| `/products/42` | `::show($show)` | the detail page | inline |
| `/products/42/edit` | `::form($form)` | the pre-filled form | inline |
| `/products/nope` | `null` | the app's own 404, with a real 404 status | — |

Adding `/products/42/history` later is **one line in `resolvers` and one method**. The
frontend is not redeployed.

---

### Example B — one app, two domains, plus CMS pages

**The goal.** `admin.acme.com` is the back office; `shop.acme.com` is the storefront;
both are served by one Laravel app and one Nuxt app. The same path must resolve
differently per domain, and marketing wants to add pages without a developer.

This one outgrows the config map, so it binds its own resolver.

<details open>
<summary><b>1. A resolver that branches on the domain</b> — <code>Support/PortalPageResolver.php</code></summary>

```php
namespace App\Support;

use AriyaTech\DynamicUI\Contracts\PageResolver;
use AriyaTech\DynamicUI\Models\Page\DynamicPage;
use App\Models\CmsPage;
use App\Models\Product;
use Illuminate\Http\Request;

class PortalPageResolver implements PageResolver
{
    public function resolve(string $path, Request $request): ?DynamicPage
    {
        // The host the USER is on. You cannot read this off the request itself: the
        // Host header here belongs to the call the FRONTEND made (your API's own
        // domain), and under SSR that call comes from the Nuxt server, not a browser.
        $domain = (string) $request->query('domain');
        $isAdmin = $domain === config('portal.admin_domain');

        return $isAdmin
            ? $this->admin($path, $request)
            : $this->storefront($path, $request);
    }

    private function admin(string $path, Request $request): ?DynamicPage
    {
        return match (true) {
            $path === '/products' => DynamicPage::tableFrom(
                    route('admin.products.tableData'),   // index-data → the COLUMNS
                    route('admin.products.index'),       // index      → the ROWS
                    'products',
                )
                ->title(trans('product::product.products'))
                ->layout('admin'),

            default => null,
        };
    }

    private function storefront(string $path, Request $request): ?DynamicPage
    {
        // Same path, different page: the storefront gets cards, not an admin table,
        // and a public endpoint rather than the guarded one.
        if ($path === '/products')
        {
            return DynamicPage::cards(
                    Product::publicTable(),
                    route('shop.products.index'),
                    'products',
                )
                ->title(trans('shop::shop.browse'))
                ->layout('customer');
        }

        // Anything else: a CMS page, if marketing has published one at this slug.
        $page = CmsPage::where('slug', trim($path, '/'))
            ->where('is_published', true)
            ->first();

        return $page
            ? DynamicPage::html($page->body)
                ->title($page->title)
                ->description($page->excerpt)
                ->background($page->hero_colour)     // validated frontend-side
                ->layout('customer')
                ->meta(['published_at' => $page->published_at?->toIso8601String()])
            : null;
    }
}
```
</details>

<details>
<summary><b>2. Bind it</b> — <code>Providers/AppServiceProvider.php</code></summary>

```php
use AriyaTech\DynamicUI\Contracts\PageResolver;
use App\Support\PortalPageResolver;

public function register(): void
{
    // The package binds its ConfigPageResolver with bindIf, so binding here wins and
    // the `resolvers` config map is ignored entirely.
    $this->app->bind(PageResolver::class, PortalPageResolver::class);
}
```
</details>

<details>
<summary><b>3. The frontend</b> — unchanged from Example A</summary>

```ts
dynamicUi: {
  dynamicPage: { enabled: true, layout: 'customer' },   // fallback for pages sending none
},
```

The layout switch is entirely server-side: `->layout('admin')` vs
`->layout('customer')` on the descriptor, applied with Nuxt's `setPageLayout()` on
every resolve — including client-side navigations, so crossing from an admin screen
to a storefront one swaps the whole shell.
</details>

**What you get:**

| Domain | URL | Renders |
|--------|-----|---------|
| `admin.acme.com` | `/products` | the admin table, in the `admin` layout |
| `shop.acme.com` | `/products` | the public cards grid, in the `customer` layout |
| `shop.acme.com` | `/about-us` | a CMS page, if one is published at that slug |
| `shop.acme.com` | `/anything-else` | the app's 404 |

Marketing publishes `/black-friday` in the CMS and the URL is live — no deploy on
either side.

#### Two things this example depends on

- **`::tableFrom()` vs `::table()`.** The admin branch hands over the two routes it
  already has (`index-data` + `index`) instead of building a `DynamicTable`. That
  costs the frontend one extra request but means the resolver builds nothing on a
  path it may not even match. Use inline `::table()` when the schema depends on the
  request — a per-tenant column set, a role-filtered action list — since the schema
  endpoint may not know the caller.
- **`::html()` is sanitized frontend-side.** A CMS body goes through an allowlist
  before it renders: scripts, `on*` handlers, `style`/`id` attributes and
  `javascript:` URLs are dropped. That is deliberate — the body is written by
  whoever can edit CMS rows, which is not the same trust level as your codebase — but
  it does mean a marketing page that relies on inline styles will silently lose them.
  Give them classes your frontend already ships instead.

---

## 12. State 5 — A dashboard

The landing screen of a panel, described the same way as everything else. A
`DynamicDashboard` is KPI tiles plus a widget grid; the frontend has one component for
it, so **adding a chart is a change to this file and nothing else**.

The full JSON is `NUXT_INTEGRATION.md` §12.

### The repository builds it

Same rule as every other schema here: this belongs in a Repository, not a controller.
A dashboard is the most tempting place to break that — it queries five tables and the
"just put it in the controller" version looks harmless for about a week, until the
same figures are needed by an export, a scheduled digest email, and a second guard.

```php
namespace App\Repositories;

use AriyaTech\DynamicUI\enums\BadgeColor;
use AriyaTech\DynamicUI\enums\LucideIcons;
use AriyaTech\DynamicUI\enums\ShowFieldType;
use AriyaTech\DynamicUI\Models\Dashboard\{
    CalendarEvent, CalendarResource, CalendarWidget, ChartSeries, ChartSlice, ChartWidget,
    DynamicDashboard, ListWidget, ListWidgetItem, StatCard, TableWidget
};
use AriyaTech\DynamicUI\Models\Show\ShowColumn;

class DashboardRepository
{
    public function __construct(private readonly AppointmentStats $stats) {}

    public function dashboard(): DynamicDashboard
    {
        $figures = $this->stats->forToday();          // a Service — it crosses resources

        return DynamicDashboard::make(trans('dashboard.title'))
            ->greeting(trans('dashboard.welcome', ['name' => auth()->user()->name]))
            ->icon(LucideIcons::LayoutDashboard)
            ->refreshEvery(30)
            ->stats(
                StatCard::make('today', trans('dashboard.today'), $figures->today)
                    ->icon(LucideIcons::CalendarClock)
                    ->color(BadgeColor::Blue)
                    ->trend($figures->todayTrend)
                    ->sparkline($figures->last7Days)
                    ->link('/appointments'),

                StatCard::make('patients', trans('dashboard.patients'), $figures->patients)
                    ->icon(LucideIcons::Users)
                    ->color(BadgeColor::Green)
                    ->link('/patients'),

                // A SERVER-FORMATTED value: a string is printed verbatim, so the
                // tenant's own currency formatting survives. A number here would be
                // re-formatted by the frontend in the viewer's locale instead.
                StatCard::make('revenue', trans('dashboard.revenue'), $figures->revenueFormatted)
                    ->icon(LucideIcons::Banknote)
                    ->color(BadgeColor::Emerald),

                // Zero is a perfectly ordinary tile. Do not filter it out.
                StatCard::make('cancelled', trans('dashboard.cancelled'), $figures->cancelled)
                    ->icon(LucideIcons::CalendarX2)
                    ->color(BadgeColor::Red)
                    ->link('/appointments?status=cancelled'),
            )
            ->widgets(
                ChartWidget::area($figures->months)
                    ->title(trans('dashboard.revenue_overview'))
                    ->series(ChartSeries::make(trans('dashboard.this_year'), $figures->revenueByMonth))
                    ->valuePrefix(config('app.currency_symbol'))
                    ->twoThirds(),

                ChartWidget::donut()
                    ->title(trans('dashboard.by_status'))
                    ->slices(...$figures->statusSlices())
                    ->centerLabel(trans('navigation.appointments'))
                    ->third(),

                ListWidget::make()
                    ->title(trans('dashboard.top_doctors'))
                    ->items(...$figures->topDoctors())
                    ->link('/doctors', trans('common.view_all'))
                    ->third(),

                TableWidget::make()
                    ->title(trans('dashboard.upcoming'))
                    ->columns([
                        ShowColumn::make('patient', trans('dashboard.patient')),
                        ShowColumn::make('doctor', trans('navigation.doctors')),
                        ShowColumn::make('at', trans('dashboard.scheduled_at'), ShowFieldType::DateTime),
                        ShowColumn::badge('status', trans('common.status'), [
                            'confirmed' => BadgeColor::Green,
                            'pending'   => BadgeColor::Amber,
                        ]),
                    ])
                    ->rows($figures->upcomingRows())
                    ->emptyText(trans('dashboard.nothing_upcoming'))
                    ->link('/appointments', trans('common.view_all'))
                    ->twoThirds(),

                CalendarWidget::make($figures->weekDates)
                    ->title(trans('dashboard.schedule_title'))
                    ->subtitle(trans('dashboard.schedule_subtitle'))
                    ->resources(...$figures->doctorsAsResources())
                    ->availability(...$figures->shifts())
                    ->events(...$figures->bookingsAsEvents()),
            );
    }
}
```

### Serving it

Either from a resolver, so `/dashboard` needs no frontend route at all:

```php
// config/dynamic-ui.php → pages.resolvers
'dashboard' => fn () => DynamicPage::dashboard(
    app(DashboardRepository::class)->dashboard(),
)->layout('admin'),
```

…or from a controller, for a host that routes its own dashboard page:

```php
public function index(DashboardRepository $repository)
{
    return response()->json(['dashboard' => $repository->dashboard()]);
}
```

### Five things worth getting right

- **`StatCard::value` — number or string, and it matters.** A number is localised by
  the frontend, which knows the viewer's locale. A string is printed verbatim, which is
  how a currency total already formatted in the tenant's convention survives. Use
  `->affix('$')` when you want the number formatted *and* decorated.
- **`trend()` is signed.** The arrow and the red/green come from the sign, so `-3` and
  `3` are two different cards. Never send an absolute value plus a direction flag.
- **`->points()` dispatches on the chart type.** `ChartWidget::bar()->points([...])`
  fills `series`; the same call on `donut()` fills `slices`. That is deliberate — the
  same `label => value` data genuinely is both shapes, and a helper that picked one
  would silently produce an empty donut.
- **`TableWidget` is a show-page `TableSection`.** Badge columns, money columns, image
  cells, row tints and remote sorting all work here because it is literally the same
  payload and the same renderer. If you need filtering and paging, that is a `table`
  dynamic page — link to it instead of embedding it.
- **`refreshEvery()` is in SECONDS.** The frontend clamps to a floor of 5, because a
  misread unit turns into a request storm that is very hard to attribute server-side.
  Send it for anything an operator watches; leave it off for a report.

---

## 13. The triad, with the base classes

§7 builds a resource longhand. This is the same resource with `ResourceForm`,
`ResourceShow` and `ResourceTable` (`README.md` Part 5). The JSON is identical —
what changes is that the create/edit split stops being re-derived per resource.

### 13.1 The schema classes

```php
namespace Modules\Clinic\Schemas\Admin;

use AriyaTech\DynamicUI\enums\FormMethods;
use AriyaTech\DynamicUI\enums\LucideIcons;
use AriyaTech\DynamicUI\Models\Form\Inputs\DynamicInput;
use AriyaTech\DynamicUI\Models\Form\Inputs\SelectInput;
use AriyaTech\DynamicUI\Models\Show\Sections\KeyValueSection;
use AriyaTech\DynamicUI\Models\Show\ShowAction;
use AriyaTech\DynamicUI\Models\Show\ShowField;
use AriyaTech\DynamicUI\Models\Table\ColumnAction;
use AriyaTech\DynamicUI\Models\Table\TableColumn;
use AriyaTech\DynamicUI\Schemas\{ResourceForm, ResourceShow, ResourceTable};
use Modules\Clinic\Models\Service;

final class ServiceForm extends ResourceForm
{
    /** @param Service|null $model */
    protected function submitUrl(mixed $model): string
    {
        return $model
            ? route('admin.services.edit', $model->id)
            : route('admin.services.create');
    }

    protected function redirectTo(mixed $model): string|array|null
    {
        return '/services';
    }

    protected function createTitle(): ?string
    {
        return trans('clinic::service.create_service');
    }

    protected function editTitle(mixed $model): ?string
    {
        return trans('clinic::service.edit_service');
    }

    protected function actionLabel(mixed $model): ?string
    {
        return $model ? trans('clinic::service.update') : trans('clinic::service.save');
    }

    /** @param Service|null $model */
    protected function fields(mixed $model): array
    {
        return [
            DynamicInput::text('name', trans('clinic::service.name'))->value($model?->name),
            DynamicInput::textarea('description', trans('clinic::service.description'))
                ->required(false)->value($model?->description),
            SelectInput::make('parent_id', trans('clinic::service.parent'))
                ->required(false)
                ->staticOptions($this->parentOptions($model))
                ->value($model?->parent_id),
            DynamicInput::number('price', trans('clinic::service.price'))->value($model?->price),
            DynamicInput::boolean('is_active', trans('clinic::service.is_active'))
                ->required(false)->value($model?->is_active ?? true),
        ];
    }

    /** Still a private method on the schema class — it is presentation, not data access. */
    private function parentOptions(?Service $model): array { /* … */ }
}

final class ServiceShow extends ResourceShow
{
    /** @param Service $model */
    protected function title(mixed $model): string { return $model->name; }

    protected function subtitle(mixed $model): ?string { return trans('clinic::service.service'); }

    protected function icon(mixed $model): LucideIcons|string|null { return LucideIcons::Stethoscope; }

    /** @param Service $model */
    protected function actions(mixed $model): array
    {
        return [
            ShowAction::link(
                trans('common.edit'),
                route('nuxt_admin.services.edit', $model->id),
                LucideIcons::Pen,
            ),
        ];
    }

    /** @param Service $model */
    protected function sections(mixed $model): array
    {
        return [
            KeyValueSection::make(trans('clinic::service.service'), LucideIcons::Stethoscope)
                ->add(ShowField::text(trans('clinic::service.name'), $model->name))
                ->add(ShowField::money(trans('clinic::service.price'), $model->price))
                ->add(ShowField::boolean(trans('clinic::service.is_active'), $model->is_active))
                ->add(ShowField::number(trans('clinic::service.appointments_count'), $model->appointments_count)),
        ];
    }
}

final class ServiceTable extends ResourceTable
{
    // The constructor is the whole reason this is a class and not a static
    // method: the same table has a different action set per guard.
    public function __construct(private readonly string $guard = 'admin') {}

    protected function columns(): array
    {
        return [
            TableColumn::text('name', trans('clinic::service.name')),
            TableColumn::money('price', trans('clinic::service.price')),
            TableColumn::toggle('is_active', link: route('admin.services.toggle', ':id')),
            TableColumn::actions('actions')->actions($this->rowActions()),
        ];
    }

    private function rowActions(): array
    {
        $actions = [ColumnAction::showAction(route('nuxt_admin.services.show', ':id'))];

        if ($this->guard === 'admin')
        {
            $actions[] = ColumnAction::editAction(route('nuxt_admin.services.edit', ':id'));
            $actions[] = ColumnAction::deleteAction(route('admin.services.delete', ':id'));
        }

        return $actions;
    }

    protected function createUrl(): ?string
    {
        return $this->guard === 'admin' ? route('nuxt_admin.services.create') : null;
    }

    protected function createLabel(): ?string { return trans('clinic::service.create_service'); }
    protected function exportUrl(): ?string   { return route('admin.services.export'); }
    protected function editableUrl(): ?string { return route('admin.services.cell'); }
    protected function dataUrl(): ?string     { return route('admin.services.index'); }
    protected function dataKey(): ?string     { return 'services'; }
    protected function enableCards(): bool    { return true; }
}
```

### 13.2 The repository shrinks to data access

Which is what it was always supposed to be. It loads the record and hands it over;
it no longer knows what a `KeyValueSection` is.

```php
class ServiceRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct(Service::class);
    }

    public function index($filters): LengthAwarePaginator
    {
        return Service::prepareDBQuery(Service::query(), $filters);
    }

    public function show(string $id): Service
    {
        // The eager-loads the show page needs live HERE, with the query — the
        // schema class describes a record it is handed, it does not fetch one.
        return Service::withCount('appointments')->findOrFail($id);
    }

    public function store($data): Service  { return Service::create($data); }
    public function update(string $id, mixed $data): Service { /* … */ }
    public function delete(string $id): bool { /* … */ }
}
```

### 13.3 The controller

```php
class ServiceController extends Controller
{
    public function __construct(private readonly ServiceRepository $repository) {}

    public function indexTableData()
    {
        return jsonResponse(['table_data' => (new ServiceTable)->build()]);
    }

    public function create()
    {
        return jsonResponse(['data' => (new ServiceForm)->build()]);
    }

    public function edit(Service $service)
    {
        return jsonResponse(['data' => (new ServiceForm)->build($service)]);
    }

    public function show(string $id)
    {
        return jsonResponse(['show' => (new ServiceShow)->build($this->repository->show($id))]);
    }
}
```

### 13.4 …or no controller at all

The three `page()` methods make the whole resource a §10 resolver, and then the
frontend needs no route and the backend no controller:

```php
// config/dynamic-ui.php → pages.resolvers
'services'           => fn ()    => (new ServiceTable)->page(),
'services/create'    => fn ()    => (new ServiceForm)->page(),
'services/{id}/edit' => fn ($id) => (new ServiceForm)->page(Service::findOrFail($id)),
'services/{id}/show' => fn ($id) => (new ServiceShow)->page(
    Service::withCount('appointments')->findOrFail($id),
),
```

Order matters: concrete paths above `{placeholder}` ones, or `services/create`
matches `services/{id}/edit` first (§10.5).

### 13.5 The FormRequest stops duplicating the form

`ResourceForm::rules()` derives the rules from the inputs, so the two cannot drift:

```php
class ServiceRequest extends FormRequest
{
    public function rules(): array
    {
        $service = $this->route('service');

        // The MODE matters: a field required on create may be optional on an
        // edit that already has a value, and the form knows which it is.
        return (new ServiceForm)->rules($service);
    }
}
```

---

## 14. Custom components

<a id="14-custom-components"></a>

Sometimes the right control is one the library has never heard of — a tooth
chart, a seat map, a signature pad wired to your own canvas. `custom` is the
escape hatch: **the server declares the field, the host renders it.**

The backend's half is the same shape as any other input, plus a `component` NAME
and whatever props that component needs.

### 14.1 A custom FORM field

```php
use AriyaTech\DynamicUI\Models\Form\Inputs\DynamicInput;

DynamicInput::customComponent('teeth', trans('record.teeth'), 'TeethSelector')
    ->componentProps([
        'notation' => 'FDI',
        'teeth'    => TreatmentRecord::FDI_TEETH,
    ])
    ->required(false)
    ->value($record?->teeth ?? []);
```

It submits under its `name` like any other field, and it keeps its position in
the server-declared order, so it validates and saves with everything else:

```php
'teeth'   => ['nullable', 'array'],
'teeth.*' => ['integer', Rule::in(TreatmentRecord::FDI_TEETH)],
```

> The value is **client input like any other**. A custom component is a
> rendering decision, not a trust boundary — validate it exactly as hard as a
> text field.

### 14.2 A custom SHOW section

The read-only counterpart, for a detail page:

```php
use AriyaTech\DynamicUI\Models\Show\Sections\CustomSection;

CustomSection::make('TeethChart')
    ->title(trans('record.teeth'))
    ->icon(LucideIcons::Smile)
    ->componentProps([
        'notation' => 'FDI',
        'teeth'    => TreatmentRecord::FDI_TEETH,
        'value'    => $record->teeth ?? [],
        'readonly' => true,
    ]);
```

### 14.3 The frontend half — register it once

Since **1.13.1** the host registers its components and the library resolves them:

```ts
// a Nuxt plugin
export default defineNuxtPlugin(() => ({
  provide: {
    dynamicUiCustomComponents: { TeethSelector, TeethChart },
  },
}))
```

That matters to a BACKEND developer for one reason: it is what lets a screen
carrying a custom widget be an ordinary dynamic page (§10). Before it, every
such screen needed a hand-written host page whose only job was passing a
`#custom` slot down — so declaring a `CustomComponentInput` quietly cost the
frontend a page file.

Lookup ignores case and separators, so `TeethChart`, `teeth-chart` and
`teeth_chart` all find the same component.

> **The name is a contract.** Send a `component` the host has not registered and
> the field renders **nothing** — no error, no warning, and an empty slot looks
> exactly like a field the schema chose to omit. If a custom field is missing
> from a screen, check the spelling on both sides first.

### 14.4 When NOT to reach for it

`custom` bypasses everything the library gives you for free: validation display,
the RTL and dark-mode treatment, the grid, and the value plumbing. Use a built-in
where one fits. A good rule is that `custom` earns its place when no combination
of selects and inputs would say the same thing — "these two molars" is a chart,
not a multi-select.
