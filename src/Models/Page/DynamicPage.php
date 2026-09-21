<?php

namespace AriyaTech\DynamicUI\Models\Page;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\enums\DynamicPageType;
use AriyaTech\DynamicUI\enums\LucideIcons;
use AriyaTech\DynamicUI\Models\Dashboard\DynamicDashboard;
use AriyaTech\DynamicUI\Models\Form\DynamicForm;
use AriyaTech\DynamicUI\Models\Form\TabbedForm;
use AriyaTech\DynamicUI\Models\Show\DynamicShow;
use AriyaTech\DynamicUI\Models\Table\DynamicTable;
use AriyaTech\DynamicUI\Models\Tree\DynamicTree;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * A whole PAGE, resolved from a URL (NUXT_INTEGRATION.md §10).
 *
 * Every other model here describes one *part* of a screen — a form, a table, a
 * detail view. This one answers the question before that: **"what is this URL?"**
 * The frontend ships a single catch-all route that sends any unmatched path here,
 * and whatever comes back is what renders. So adding a screen stops being a
 * frontend change at all — no new page file, no redeploy of the SPA.
 *
 * The wrapped schema is UNCHANGED. `DynamicPage::table($table, ...)` sends exactly
 * the `table_data` that `indexTableData` sends; `::show($show)` sends exactly the
 * `show` that the show endpoint sends. There is one payload shape per type, used by
 * both entry points, which is what keeps a resolved route and a hand-routed one
 * behaving identically.
 *
 * Building one:
 *
 *   // A table — note it needs the INDEX url too, since a table schema has never
 *   // carried one (a hand-written page supplied it by knowing its own resource).
 *   DynamicPage::table(Product::table(), route('api.products.index'), 'products')
 *       ->title(trans('product::product.products'))
 *       ->icon(LucideIcons::Package);
 *
 *   // A form or a detail page — these already carry their own title and chrome.
 *   DynamicPage::form($product->form());
 *   DynamicPage::show($product->show());
 *
 *   // Server-authored markup.
 *   DynamicPage::html('<h1>Terms</h1><p>…</p>')->title('Terms of service');
 *
 * Return it from a {@see \AriyaTech\DynamicUI\Contracts\PageResolver}, or straight
 * from a controller as `['page' => $page]`.
 */
class DynamicPage implements Arrayable, JsonSerializable {

    use SerializesToJson;

    public ?string $title = null;
    public ?string $description = null;
    /** A Lucide name, or an image URL the frontend renders as an <img> (§6.0). */
    public LucideIcons|string|null $icon = null;
    /** A hex colour or image URL painted behind the page (§2.16). */
    public ?string $background = null;
    /**
     * Which frontend layout wraps this page — 'admin', 'customer', … .
     *
     * Server-driven because it has to be: the frontend registers ONE route for every
     * dynamic page, so a layout fixed there would put an admin table and a
     * customer-facing detail page in the same shell. This side is the only one that
     * knows which a given URL is — the same knowledge that picks the page type.
     */
    public ?string $layout = null;
    /** Extra server data, kept off the root. */
    public array $meta = [];

    /**
     * @param DynamicPageType $type      which schema `$schema` is
     * @param mixed           $schema    the §2/§3/§6/§7/§8 payload, or null for `html`
     * @param string|null     $dataUrl   rows endpoint — required for table/cards/tree
     * @param string|null     $dataKey   response key holding the rows ("products")
     * @param string|null     $html      markup, for the `html` type only
     * @param string|null     $schemaUrl schema endpoint, when `$schema` isn't inline
     */
    public function __construct(
        public DynamicPageType $type,
        public mixed           $schema = null,
        public ?string         $dataUrl = null,
        public ?string         $dataKey = null,
        public ?string         $html = null,
        public ?string         $schemaUrl = null,
    ) {
    }

    // ------------------------------------------------------------------
    // Named constructors — one per type, each taking the object it wraps
    // ------------------------------------------------------------------

    public static function form(DynamicForm $form): self
    {
        return new self(DynamicPageType::Form, $form);
    }

    public static function tabbedForm(TabbedForm $form): self
    {
        return new self(DynamicPageType::TabbedForm, $form);
    }

    public static function show(DynamicShow $show): self
    {
        return new self(DynamicPageType::Show, $show);
    }

    /**
     * A dashboard — KPI tiles plus a widget grid (§12).
     *
     * Like a form and a show page, it carries its own title, description and
     * icon, so the page-level chrome below is redundant for it and is ignored
     * rather than drawn a second time above the dashboard's own header.
     */
    public static function dashboard(DynamicDashboard $dashboard): self
    {
        return new self(DynamicPageType::Dashboard, $dashboard);
    }

    /**
     * An index table.
     *
     * `$dataUrl` is the resource's ordinary index endpoint — the one that answers
     * the §4 filter request. It is a separate argument because a `table_data`
     * schema has never carried it: a hand-written page knew its own resource, and a
     * resolved one cannot.
     *
     * `$dataKey` is the response key the rows sit under (`products` for
     * `{"products": {"data": […]}}`). Optional — the frontend finds the paginated
     * collection on its own when it is omitted — but pass it when the response
     * carries more than one collection.
     */
    public static function table(DynamicTable $table, string $dataUrl, ?string $dataKey = null): self
    {
        return new self(DynamicPageType::Table, $table, $dataUrl, $dataKey);
    }

    /** The same table, opened in its cards view instead of rows (§3.4). */
    public static function cards(DynamicTable $table, string $dataUrl, ?string $dataKey = null): self
    {
        return new self(DynamicPageType::Cards, $table, $dataUrl, $dataKey);
    }

    /**
     * A table described by its TWO EXISTING ENDPOINTS, instead of an inline schema.
     *
     * A resource already has both: `index-data` (`indexTableData`) for the columns
     * and `index` for the rows. A resolver that just hands those over never builds
     * a `DynamicTable` it might not need, and the resolve response stays small:
     *
     *   DynamicPage::tableFrom(
     *       route('admin.products.tableData'),   // index-data → the columns
     *       route('admin.products.index'),       // index      → the rows
     *       'products',
     *   );
     *
     * Use {@see self::table()} instead when the schema depends on the request — a
     * per-tenant column set, a role-filtered action list — since that saves the
     * extra round trip and the schema endpoint may not know the requesting user.
     */
    public static function tableFrom(string $schemaUrl, string $dataUrl, ?string $dataKey = null): self
    {
        return new self(DynamicPageType::Table, null, $dataUrl, $dataKey, null, $schemaUrl);
    }

    /** {@see self::tableFrom()}, opened in the cards view. */
    public static function cardsFrom(string $schemaUrl, string $dataUrl, ?string $dataKey = null): self
    {
        return new self(DynamicPageType::Cards, null, $dataUrl, $dataKey, null, $schemaUrl);
    }

    /** {@see self::tableFrom()} for a tree: `tree-data` + an UNPAGINATED index. */
    public static function treeFrom(string $schemaUrl, string $dataUrl, ?string $dataKey = null): self
    {
        return new self(DynamicPageType::Tree, null, $dataUrl, $dataKey, null, $schemaUrl);
    }

    /**
     * A tree. Serve `$dataUrl` UNPAGINATED — the frontend nests the whole flat list
     * client-side (§8.1), so a paginated endpoint silently truncates the hierarchy.
     */
    public static function tree(DynamicTree $tree, string $dataUrl, ?string $dataKey = null): self
    {
        return new self(DynamicPageType::Tree, $tree, $dataUrl, $dataKey);
    }

    /**
     * Server-authored markup: a terms page, a printable notice, a release note.
     * For a dashboard use {@see dashboard()} — `html` predates it and would make
     * the backend hand-render what §12 describes as data.
     *
     * The frontend SANITIZES this against an allowlist before rendering — scripts,
     * event handlers, `style` attributes and `javascript:` URLs do not survive. So
     * do not ship anything here that depends on them; it will silently not appear.
     */
    public static function html(string $html): self
    {
        return new self(DynamicPageType::Html, null, null, null, $html);
    }

    // ------------------------------------------------------------------
    // Fluent chrome
    // ------------------------------------------------------------------

    public function title(?string $title): self
    {
        $this->title = $title;
        return $this;
    }

    public function description(?string $description): self
    {
        $this->description = $description;
        return $this;
    }

    public function icon(LucideIcons|string|null $icon): self
    {
        $this->icon = $icon;
        return $this;
    }

    /**
     * A backdrop: a hex colour (`#0f172a`) or an image URL — absolute `http(s)`, a
     * base64 `data:image/…`, or a root-relative path. The frontend VALIDATES it
     * before it reaches the style attribute, so an unrecognised value degrades to
     * the default surface rather than breaking the page.
     */
    public function background(?string $background): self
    {
        $this->background = $background;
        return $this;
    }

    /**
     * The frontend layout this page renders inside — `'admin'`, `'customer'`, … .
     *
     * Name a layout the frontend actually has; an unknown one leaves the page in
     * the catch-all route's fallback layout. Omit it to use that fallback.
     */
    public function layout(?string $layout): self
    {
        $this->layout = $layout;
        return $this;
    }

    /** Extra data the host frontend reads; ignored by the library's renderers. */
    public function meta(array $meta): self
    {
        $this->meta = array_merge($this->meta, $meta);
        return $this;
    }

    /** The rows endpoint, when it wasn't given to the named constructor. */
    public function dataUrl(string $dataUrl, ?string $dataKey = null): self
    {
        $this->dataUrl = $dataUrl;
        $this->dataKey = $dataKey ?? $this->dataKey;
        return $this;
    }

    public function toArray(): array
    {
        $payload = [
            'type' => $this->type->value,
        ];

        // Optional chrome is OMITTED rather than sent as null. The frontend treats
        // an absent title as "this type carries its own" — a show page and a form
        // already render their heading from their schema, and emitting an empty one
        // here would draw a second, blank header above it.
        foreach ([
            'title'       => $this->title,
            'description' => $this->description,
            'background'  => $this->background,
            'layout'      => $this->layout,
        ] as $key => $value)
        {
            if (filled($value))
            {
                $payload[$key] = $value;
            }
        }

        if ($this->icon !== null)
        {
            $payload['icon'] = $this->icon instanceof LucideIcons ? $this->icon->value : $this->icon;
        }

        if ($this->type === DynamicPageType::Html)
        {
            $payload['html'] = $this->html ?? '';
        }
        elseif ($this->schema !== null)
        {
            // `toArray()` rather than the object: the schema models are Arrayable and
            // JsonSerializable, but this array is also read by code that never goes
            // through json_encode (tests, a resolver that caches the payload), and
            // those would otherwise get an object where the contract promises a map.
            $payload['schema'] = $this->schema instanceof Arrayable
                ? $this->schema->toArray()
                : $this->schema;
        }

        if ($this->type->needsRows())
        {
            $payload['dataUrl'] = $this->dataUrl;

            if (filled($this->dataKey))
            {
                $payload['dataKey'] = $this->dataKey;
            }

            // Only when the schema wasn't inlined — a payload carrying both would
            // have the frontend ignore the URL, so emitting it would be noise that
            // reads like a second source of truth.
            if (! isset($payload['schema']) && filled($this->schemaUrl))
            {
                $payload['schemaUrl'] = $this->schemaUrl;
            }
        }

        if ($this->meta !== [])
        {
            $payload['meta'] = $this->meta;
        }

        return $payload;
    }
}
