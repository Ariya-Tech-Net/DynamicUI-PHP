# Schema Classes

Four abstract classes — `ResourceForm`, `ResourceShow`, `ResourceTable` and
`ResourcePages` — that absorb the part of every resource screen that is identical
everywhere.

**Start here when adding a resource.** The raw builders ([[Forms]], [[Show-Pages]],
[[Tables-and-Cards]]) are what these call; use them directly only for a one-off with no
create/edit pair — a report, a settings page.

Reference: `README.md` Part 5 (PHP repo).

---

## The problem they solve

Every `getDynamicForm(?Model $m)` ever written opens the same way:

```php
$form = DynamicForm::make(
    submitLink: $service ? route('admin.services.edit', $service->id) : route('admin.services.create'),
    redirectTo: '/services',
)
    ->method(FormMethods::Post)
    ->title($service ? __('Edit service') : __('New service'))
    ->actionButton($service ? __('Update') : __('Save'));
```

Five lines of ternary on `$service`, then — at the bottom, where nobody looks — the
fields, which are the only part about this resource.

Re-deriving that per resource is exactly why it drifts. Every codebase that has done
this for a year has at least one form that forgot `->actionButton()`, one that POSTs an
update to the create route, and one that sets `redirectTo` on create but not on edit.

```php
class ServiceForm extends ResourceForm
{
    protected function submitUrl(mixed $model): string
    {
        return $model
            ? route('admin.services.edit', $model->id)
            : route('admin.services.create');
    }

    protected function redirectTo(mixed $model): string|array|null { return '/services'; }
    protected function createTitle(): ?string { return __('New service'); }
    protected function editTitle(mixed $model): ?string { return __('Edit service'); }

    protected function fields(mixed $model): array
    {
        return [
            DynamicInput::text('name', __('Name'))->value($model?->name),
            DynamicInput::number('price', __('Price'))->value($model?->price),
        ];
    }
}
```

**The JSON is byte-identical.** This is a factoring, not a second dialect.

---

## The four

| Class | Required | Then |
|---|---|---|
| `ResourceForm` | `fields()`, `submitUrl()` | `redirectTo`, `method`, `createTitle`/`editTitle`, `actionLabel`, `cancelLabel`, `background`, `finish` |
| `ResourceShow` | `title()`, and **one of** `sections()` / `tabs()` | `subtitle`, `icon`, `actions`, `background`, `finish` |
| `ResourceTable` | `columns()` | `dataUrl`, `dataKey`, `createUrl`/`createLabel`, `exportUrl`, `editableUrl`, `defaultSort`, `perPage`, `enableCards`, `finish` |
| `ResourcePages` | `title()` | `resourceTable/Form/Show`, `find`, `icon`, `layout`, `dataUrl`, `dataKey`, `asCards` |

The first three have `build()` (the value object) and `page()` (a [[Dynamic-Pages]]
descriptor); `ResourceForm` also has `rules()`, which derives the FormRequest rules from
the inputs so the two cannot drift.

`ResourcePages` is the odd one out: it has the four ENTRY POINTS instead
(`index`/`create`/`edit`/`show`), and unlike the others none of them is `final` — a
resolver legitimately diverges where a schema builder does not.

---

## Four things to know

### `sections()` or `tabs()`, never both

Most detail pages are one tab of sections, and spelling that out longhand means
inventing a tab key and a tab label for a tab the user never sees as a tab.
`sections()` skips it — they land in an implicit `overview` tab, which the frontend
renders with no tab bar.

Implementing **both** throws a `LogicException` at build time. Picking a winner
silently would make half the page vanish, and the cause is almost always a
half-finished rename.

### `build()` is final

The failure mode of a base class like this is a subclass that overrides the assembly
and quietly stops applying one hook — usually the edit `method()`, which then POSTs
an update and looks fine until something depends on the verb.

The hooks are the extension surface. If one is missing, add a hook — and if you only
need one last touch, that is what `finish()` is for.

### `$model` is `mixed`, not `?Model`

A form is routinely built from something that is not a model: a settings array, a
DTO, a request in progress. Nothing in the base class calls a model method, so typing
it to `Model` would exclude those for no benefit. Narrow it in your subclass's
docblock:

```php
/** @param Service|null $model */
protected function fields(mixed $model): array
```

### `ResourceTable` does not replace `Model::table()`

`SearchableModel::table()` is still right for a table the **model** owns and every
caller sees the same way.

`ResourceTable` is for the case a static method handles badly: a table whose shape
depends on **who is asking** — a different action set per guard, a column only a
super-admin sees, a create button gated on a permission. A static method has no
constructor to take the guard; a class does.

```php
public function __construct(private readonly string $guard = 'admin') {}
```

---

## They make a resolver one line per screen

Either with the three builders directly:

```php
// config/dynamic-ui.php → pages.resolvers
'services'           => fn ()    => (new ServiceTable)->page(),
'services/create'    => fn ()    => (new ServiceForm)->page(),
'services/{id}/edit' => fn ($id) => (new ServiceForm)->page(Service::findOrFail($id)),
'services/{id}/show' => fn ($id) => (new ServiceShow)->page(Service::findOrFail($id)),
```

…or through `ResourcePages`, which hangs the title, icon and layout on all four and
returns **null** for a missing record so the frontend renders its own 404:

```php
class ServicePages extends ResourcePages
{
    protected function title(): string { return trans('clinic::service.services'); }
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

Its show hook is `detailSchema()`, not `showSchema()` — hosts already have that name
with a narrower `Model` parameter, and PHP forbids narrowing a `mixed` override, so
reusing it would fatal them at boot.

Concrete paths above `{placeholder}` ones, or `services/create` matches
`services/{id}/edit` first. See [[Dynamic-Pages]].

`ResourceTable::page()` **throws** when `dataUrl()` is unimplemented, rather than
emitting a descriptor with a null rows endpoint — that renders an empty table and no
error, which is a long way to debug from.

---

## Where the queries go

Not here. A schema class describes a screen it is **handed** a record for; the
Repository loads it.

```php
// Repository
public function show(string $id): Service
{
    return Service::withCount('appointments')->findOrFail($id);
}

// Controller
return jsonResponse(['show' => (new ServiceShow)->build($this->repository->show($id))]);
```

Keeping the two apart is what lets the same `ServiceShow` render a model loaded with
different eager-loads by different callers — a list preview and a full detail page.
