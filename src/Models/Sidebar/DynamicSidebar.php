<?php

namespace AriyaTech\DynamicUI\Models\Sidebar;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\Contracts\PageResolver;
use AriyaTech\DynamicUI\enums\LucideIcons;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use JsonSerializable;
use Throwable;

/**
 * A schema-driven sidebar navigation — the counterpart of
 * `<DuiSidebar>` in the Nuxt layer. Return it from a controller and the
 * frontend renders the full panel shell without hard-coding any route.
 *
 *   return DynamicSidebar::make('Dental Clinic', '/admin')
 *       ->logo('/images/logo.png')
 *       ->variant('panel')
 *       ->item(SidebarItem::make('/admin/dashboard', 'Dashboard', LucideIcons::LayoutDashboard)->exact())
 *       ->item(
 *           SidebarItem::make('', 'Patients', LucideIcons::Users)->children(
 *               SidebarItem::make('/admin/patients', 'All Patients', LucideIcons::Users),
 *               SidebarItem::make('/admin/patients/create', 'New Patient', LucideIcons::UserPlus),
 *           )
 *       );
 */
class DynamicSidebar implements Arrayable, JsonSerializable {

    use SerializesToJson;

    /** @var SidebarItem[] */
    public array $items = [];

    /** False → leave the platform-settings link out ({@see withoutPlatformSettings()}). */
    private bool $platformSettingsLink = true;

    public function __construct(
        public string  $brandName,
        public string  $home = '/',
        public ?string $logo = null,
        public string  $variant = 'panel',
    ) {
    }

    public static function make(string $brandName, string $home = '/'): self
    {
        return new self($brandName, $home);
    }

    /** Set the theme variant (`panel` or `account`). */
    public function variant(string $variant): self
    {
        $this->variant = $variant;
        return $this;
    }

    /** Set the brand logo path. */
    public function logo(string $logo): self
    {
        $this->logo = $logo;
        return $this;
    }

    /** Append a nav item (flat link or collapsible group). */
    public function item(SidebarItem $item): self
    {
        $this->items[] = $item;
        return $this;
    }

    /** @param SidebarItem[] $items */
    public function items(array $items): self
    {
        foreach ($items as $item) {
            if ($item instanceof SidebarItem) {
                $this->items[] = $item;
            }
        }
        return $this;
    }

    /** Opt this sidebar out of the automatic platform-settings link. */
    public function withoutPlatformSettings(): self
    {
        $this->platformSettingsLink = false;
        return $this;
    }

    /**
     * Send each link's page descriptor with the nav, so clicking it needs no
     * `dynamic-page` request (§9.6).
     *
     * Only a POINTER is kept: a descriptor with a `schemaUrl` and no inline schema. It
     * names where the schema and rows live, so it cannot go stale. An inline schema can
     * hold live values, such as a dashboard's stats or a form's saved settings, which
     * would stay frozen at login. Those links keep resolving per click.
     *
     * Every handler runs on every session request, so list a page in `$except` when its
     * handler does real work only to be discarded here (a dashboard's stat queries).
     *
     * A failure leaves that link to resolve per click: a broken screen must not take
     * the whole session request down with it.
     *
     * @param string[] $except paths whose handlers should not run
     */
    public function preloadPages(PageResolver $resolver, Request $request, array $except = []): self
    {
        $this->preloadItems($this->items, $resolver, $request, array_map($this->pathOf(...), $except));

        return $this;
    }

    /**
     * @param SidebarItem[] $items
     * @param string[]      $except
     */
    private function preloadItems(array $items, PageResolver $resolver, Request $request, array $except): void
    {
        foreach ($items as $item)
        {
            if ($item->children)
            {
                $this->preloadItems($item->children, $resolver, $request, $except);

                continue;
            }

            $path = $this->pathOf($item->to);

            if ($item->to === '' || in_array($path, $except, true))
            {
                continue;
            }

            try
            {
                $page = $resolver->resolve($path, $request)?->toArray();
            }
            catch (Throwable $e)
            {
                report($e);

                continue;
            }

            if (isset($page['schemaUrl']) && ! isset($page['schema']))
            {
                $item->page = $page;
            }
        }
    }

    /** The URL's path, the form a resolver matches on: hosts also link with absolute URLs. */
    private function pathOf(string $to): string
    {
        return '/' . trim((string) (parse_url($to, PHP_URL_PATH) ?? ''), '/');
    }

    public function toArray(): array
    {
        $items = $this->items;

        $link = $this->platformSettingsItem($items);

        if ($link !== null)
        {
            $items = $this->withSettingsLink($items, $link);
        }

        return array_filter([
            'brandName' => $this->brandName,
            'home'      => $this->home,
            'logo'      => $this->logo,
            'variant'   => $this->variant,
            'nav'       => array_map(fn (SidebarItem $i) => $i->toArray(), $items),
        ], fn ($v) => $v !== null);
    }

    /**
     * The link to the package's platform settings screen, or null when it should
     * not appear.
     *
     * Added at SERIALISATION rather than by the host, because the point of the
     * ALLOW_EDIT_PLATFORM_SETTING flag is that turning it on is the whole job.
     * It stays out of the way everywhere it could be wrong:
     *
     *  - only on the `panel` variant — an `account` sidebar is a customer's;
     *  - never when the Gate ability configured for the screen denies it, so the
     *    nav does not advertise a screen the API would refuse (§9.6);
     *  - never twice — a host that already links the path keeps its own item.
     *
     * @param SidebarItem[] $items
     */
    private function platformSettingsItem(array $items): ?SidebarItem
    {
        if (! $this->platformSettingsLink
            || $this->variant !== 'panel'
            || ! function_exists('config')
            || ! config('dynamic-ui.platform_settings.enabled', false)
            || ! config('dynamic-ui.platform_settings.sidebar', true))
        {
            return null;
        }

        $path = '/' . trim((string) config('dynamic-ui.platform_settings.path', '/ui-settings'), '/');

        if ($this->linksTo($items, $path))
        {
            return null;
        }

        $ability = config('dynamic-ui.platform_settings.ability');

        if (is_string($ability) && $ability !== '' && Gate::denies($ability))
        {
            return null;
        }

        return SidebarItem::make($path, trans('dynamic-ui::platform.title'), LucideIcons::SlidersHorizontal);
    }

    /**
     * Put the link in the "Settings" group — the first top-level group with the
     * Settings icon, which is how a panel marks its system section — or, when
     * there is none, a new group of its own at the end.
     *
     * The group is CLONED before the child is added: `$this->items` holds the
     * host's objects, and serialising must not change them, or a second
     * `toArray()` would find the link already there.
     *
     * @param SidebarItem[] $items
     * @return SidebarItem[]
     */
    private function withSettingsLink(array $items, SidebarItem $link): array
    {
        foreach ($items as $index => $item)
        {
            if ($item->children && $item->icon === LucideIcons::Settings)
            {
                $group = clone $item;
                $group->child($link);
                $items[$index] = $group;

                return $items;
            }
        }

        $items[] = SidebarItem::make('', trans('dynamic-ui::platform.sidebar_group'), LucideIcons::Settings)->child($link);

        return $items;
    }

    /**
     * Whether any item, at any depth, already points at `$path`. Compared on the
     * URL's PATH, because hosts commonly link with an absolute frontend URL
     * (`route('nuxt_admin.platform-settings.index')`).
     *
     * @param SidebarItem[] $items
     */
    private function linksTo(array $items, string $path): bool
    {
        foreach ($items as $item)
        {
            $to = '/' . trim((string) (parse_url($item->to, PHP_URL_PATH) ?? ''), '/');

            if ($item->to !== '' && ($to === $path || str_ends_with($to, $path)))
            {
                return true;
            }

            if ($this->linksTo($item->children, $path))
            {
                return true;
            }
        }

        return false;
    }
}
