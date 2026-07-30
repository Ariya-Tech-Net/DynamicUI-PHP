<?php

namespace AriyaTech\DynamicUI\Models\Sidebar;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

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

    public function toArray(): array
    {
        return array_filter([
            'brandName' => $this->brandName,
            'home'      => $this->home,
            'logo'      => $this->logo,
            'variant'   => $this->variant,
            'nav'       => array_map(fn (SidebarItem $i) => $i->toArray(), $this->items),
        ], fn ($v) => $v !== null);
    }
}
