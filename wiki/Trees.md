# Trees

For hierarchies: categories, menus, org charts.

## The rows stay FLAT

The backend does **not** send nested `children`. It sends the same flat row list the index
endpoint already sends — each row carrying a parent key — and the frontend nests them.

That means **no recursive Resource, no eager-load ladder, no recursive CTE**. The existing
endpoint, its Resource, its filters and its sorting all keep working. A tree is a rendering
choice, not a second data pipeline.

The trade is explicit: **the whole tree loads at once**, so serve it *unpaginated*. Right
for categories and menus; wrong for a hundred thousand nodes.

> A paginated tree silently **re-roots every child whose parent landed on another page** —
> the hierarchy it draws is a lie. `prepareTreeQuery()` never paginates, on purpose.

## Backend

```php
class Category extends SearchableModel
{
    // CONCRETE, returns null by default — making it abstract would break every
    // existing model on upgrade. Only hierarchical models override it.
    public static function tree(string $guard = 'admin'): ?DynamicTree
    {
        return DynamicTree::make()
            ->add(TableColumn::text('name'))
            ->add(TableColumn::badge('status')->badgeColors([...]))
            ->add(TableColumn::actions('actions'))
            ->parentKey('parent_id')
            ->expandDepth(1)                 // 0 = collapsed, -1 = expand all
            ->searchable()
            ->reorderable(route('admin.categories.move'), 'position');
    }
}
```

```php
public function indexTreeData()
{
    return $this->jsonResponse(['tree_data' => Category::tree()]);
}

public function index()   // the SAME index the table uses — just unpaginated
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

### Your Resource **must** expose `parent_id`

It is the only thing that makes the flat list nestable. (And `position`, if reorderable.)

```php
return [
    'id'        => $this->id,
    'parent_id' => $this->parent_id,   // ← the tree is built from this
    'position'  => $this->position,
    'name'      => $this->name,
    'actions'   => ColumnAction::generateActions($this->id, 'category'),
];
```

## Frontend

```vue
<DynamicTreeComponent
  :schema="schema"      <!-- tree_data -->
  :rows="rows"          <!-- the flat, unpaginated rows -->
  :loading="loading"
  @dynamic-emit="onNodeAction"
  @refresh="load" />
```

You get, from the schema alone: column headers, expand/collapse, search, schema-driven node
columns (the same `display_type` dispatch a table row uses), row actions (with the built-in
delete modal), and drag re-ordering.

## Moving a node

On drop the tree POSTs to `reorderUrl` itself:

```jsonc
{ "id": 9, "parent_id": 3, "position": 1 }   // parent_id null ⇒ dropped at the root
```

`position` is the node's new **0-based index among its new siblings**.
`SearchableModel::moveTreeNode()` applies exactly that: re-parents the node and rewrites its
new siblings' positions **in a transaction**, as a whole-list pass — so it self-heals gaps
and duplicate positions and cannot interleave with a concurrent move.

> ### The cycle guard is enforced on the server too
>
> The UI already refuses to drop a node into its own subtree. But `/move` is reachable
> **without the UI** — and a node made its own ancestor **detaches that entire branch from
> every root**. The subtree doesn't error; it simply *vanishes* from the tree.
> `moveTreeNode()` re-checks and throws `422`.

## What the renderer handles for you

Two things that happen with real data:

- **Orphans** — a row whose parent isn't in the payload (filtered out, soft-deleted).
  Dropping it would silently lose data, so it is **promoted to a root**.
- **Cycles** — a row that is its own ancestor (bad data, or a botched move). It would hang a
  naive recursive walk, so anything unreachable from a root is **promoted to a root**.

Bad data degrades visibly instead of disappearing.

## Search

Client-side, over every displayable column. A hit **keeps its ancestor chain** and
auto-expands it — matching a leaf four levels down is useless if the branches stay shut.
