<?php

namespace AriyaTech\DynamicUI\Schemas;

use AriyaTech\DynamicUI\enums\LucideIcons;
use AriyaTech\DynamicUI\Models\Form\TabbedForm;
use AriyaTech\DynamicUI\Models\Page\DynamicPage;
use AriyaTech\DynamicUI\Models\Show\DynamicShow;
use AriyaTech\DynamicUI\Models\Table\DynamicTable;
use AriyaTech\DynamicUI\Models\Tree\DynamicTree;
use Illuminate\Http\Request;

/**
 * A resource's four §10 RESOLVER ENTRY POINTS — index, create, edit, show
 * (README.md Part 5).
 *
 * The other three classes in this namespace describe a screen.
 * This one answers a URL: it is what `config/dynamic-ui.php → pages.resolvers`
 * points at, and it turns a schema into a {@see DynamicPage} with the right
 * title, icon and layout on it.
 *
 *   'services'           => [ServicePages::class, 'index'],
 *   'services/create'    => [ServicePages::class, 'create'],
 *   'services/{id}/edit' => [ServicePages::class, 'edit'],
 *   'services/{id}/show' => [ServicePages::class, 'show'],
 *
 * ── Why it is here and not in every host ───────────────────────────────────
 * Because every host wrote it. The four methods are the same four everywhere —
 * find the record or return null, build the schema, wrap it in the matching
 * `DynamicPage`, hang the chrome on it — and the two details that are easy to
 * get wrong are the two that are invisible when wrong: a missing record must
 * return NULL (which the frontend renders as its own 404) rather than an empty
 * page, and a `tabbed_form` must not be wrapped as a `form`, which renders a
 * blank screen because the payload has `tabs` where the renderer wants `inputs`.
 *
 * ── The shortest possible subclass ─────────────────────────────────────────
 * Hand it the other three classes and it wires itself:
 *
 *   class ServicePages extends ResourcePages
 *   {
 *       protected function title(): string { return trans('clinic::service.services'); }
 *       protected function icon(): LucideIcons|string|null { return LucideIcons::Stethoscope; }
 *
 *       protected function resourceTable(): ?ResourceTable { return new ServiceTable; }
 *       protected function resourceForm(): ?ResourceForm   { return new ServiceForm; }
 *       protected function resourceShow(): ?ResourceShow   { return new ServiceShow; }
 *
 *       protected function find(string $id): mixed { return Service::find($id); }
 *   }
 *
 * A host that has not adopted those classes overrides {@see formSchema()} /
 * {@see detailSchema()} / {@see tableSchema()} directly and gets the same four
 * entry points out of its existing repository methods.
 *
 * ── Nothing here is final, unlike the other three ──────────────────────────
 * A resolver entry point legitimately diverges: a tree index that has to append
 * `?per_page=0`, a show page that needs a second query, a create page that is
 * only reachable for one role. `build()` on a schema class is final because
 * there is one right way to assemble a form; there is no equivalent claim about
 * answering a URL.
 */
abstract class ResourcePages {

    /** The page heading, for the types that do not carry their own. */
    abstract protected function title(): string;

    // ------------------------------------------------------------------
    // Schema sources — hand over the Part 5 builders…
    // ------------------------------------------------------------------

    protected function resourceTable(): ?ResourceTable
    {
        return null;
    }

    protected function resourceForm(): ?ResourceForm
    {
        return null;
    }

    protected function resourceShow(): ?ResourceShow
    {
        return null;
    }

    // ------------------------------------------------------------------
    // …or override these directly, for a host built on repository methods
    // ------------------------------------------------------------------

    /** A {@see DynamicTable} or a {@see DynamicTree}; null ⇒ no index page. */
    protected function tableSchema(): mixed
    {
        return $this->resourceTable()?->build();
    }

    /** A {@see \AriyaTech\DynamicUI\Models\Form\DynamicForm} or a {@see TabbedForm}. */
    protected function formSchema(mixed $model): mixed
    {
        return $this->resourceForm()?->build($model);
    }

    /**
     * A {@see DynamicShow}; null ⇒ no detail page.
     *
     * Named `detailSchema` and not `showSchema` for two reasons. It returns the
     * SCHEMA where {@see show()} returns the page, and two methods one letter
     * apart doing different things is a trap. And `showSchema(Model $record)` is
     * a name hosts already use with a NARROWER parameter type — which PHP
     * forbids overriding a `mixed` with — so reusing it would break every host
     * that has one on upgrade, at boot, with a fatal.
     */
    protected function detailSchema(mixed $model): mixed
    {
        return $this->resourceShow()?->build($model);
    }

    /** The record behind `{id}`, or null to 404. */
    protected function find(string $id): mixed
    {
        return null;
    }

    // ------------------------------------------------------------------
    // Chrome
    // ------------------------------------------------------------------

    /** A Lucide case, or an image URL (§6.0). */
    protected function icon(): LucideIcons|string|null
    {
        return null;
    }

    /**
     * Which frontend layout wraps these pages — `'admin'`, `'customer'`.
     *
     * Null leaves the catch-all route's own fallback, which is right for a host
     * with one shell and wrong the moment it has two: the frontend registers ONE
     * route for every dynamic page, so this side is the only one that knows
     * whether a given URL is an admin screen or a public one (§10.2).
     */
    protected function layout(): ?string
    {
        return null;
    }

    /** The `index` endpoint the rows come from. Required for an index page. */
    protected function dataUrl(): ?string
    {
        return null;
    }

    protected function dataKey(): ?string
    {
        return $this->resourceTable()?->rowsKey();
    }

    /** Open the index in the cards view rather than as rows (§3.4). */
    protected function asCards(): bool
    {
        return false;
    }

    // ------------------------------------------------------------------
    // The four entry points
    // ------------------------------------------------------------------

    public function index(Request $request): ?DynamicPage
    {
        $schema = $this->tableSchema();
        // The subclass's own hook wins; otherwise the ResourceTable already
        // knows its rows endpoint and there is no reason to state it twice.
        $dataUrl = $this->dataUrl() ?? $this->resourceTable()?->rowsUrl();

        if ($schema === null || $dataUrl === null)
        {
            return null;
        }

        // A tree is its own page type and its own renderer — wrapping one as a
        // table yields a flat list with the hierarchy silently discarded, which
        // looks like data loss rather than a routing mistake.
        $page = match (true)
        {
            $schema instanceof DynamicTree  => DynamicPage::tree($schema, $dataUrl, $this->dataKey()),
            $this->asCards()                => DynamicPage::cards($schema, $dataUrl, $this->dataKey()),
            $schema instanceof DynamicTable => DynamicPage::table($schema, $dataUrl, $this->dataKey()),
            default                         => null,
        };

        return $page ? $this->decorate($page, withTitle: true) : null;
    }

    public function create(Request $request): ?DynamicPage
    {
        $schema = $this->formSchema(null);

        return $schema ? $this->decorate($this->formPage($schema), withTitle: true) : null;
    }

    public function edit(string $id, Request $request): ?DynamicPage
    {
        $record = $this->find($id);

        if ($record === null)
        {
            return null;
        }

        $schema = $this->formSchema($record);

        return $schema ? $this->decorate($this->formPage($schema), withTitle: true) : null;
    }

    public function show(string $id, Request $request): ?DynamicPage
    {
        $record = $this->find($id);

        if ($record === null)
        {
            // NULL, not an empty page: the frontend renders its own 404, which is
            // the honest answer for a deleted row. An empty show page looks like
            // a record that exists and has no data.
            return null;
        }

        $schema = $this->detailSchema($record);

        // No title: a DynamicShow carries its own header, and a page-level one
        // would be drawn a second time above it (§10.2).
        return $schema instanceof DynamicShow
            ? $this->decorate(DynamicPage::show($schema), withTitle: false)
            : null;
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    /**
     * A TabbedForm is a different page type, and getting this wrong is silent: a
     * `form` descriptor carrying `tabs` renders an empty screen, because the
     * renderer looks for `inputs`.
     */
    private function formPage(mixed $schema): DynamicPage
    {
        return $schema instanceof TabbedForm
            ? DynamicPage::tabbedForm($schema)
            : DynamicPage::form($schema);
    }

    /**
     * Title and icon are applied only where the schema does NOT carry its own —
     * a show page and a form already render a heading out of their payload, so
     * setting one here would draw a second, blank header above it.
     */
    private function decorate(DynamicPage $page, bool $withTitle): DynamicPage
    {
        if ($withTitle)
        {
            $page->title($this->title())->icon($this->icon());
        }

        return $page->layout($this->layout());
    }
}
