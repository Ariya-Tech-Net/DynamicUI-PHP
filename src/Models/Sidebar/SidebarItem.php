<?php

namespace AriyaTech\DynamicUI\Models\Sidebar;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\enums\LucideIcons;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * A single navigation entry for {@see DynamicSidebar}. Flat items are links;
 * items with {@see children()} become collapsible groups (the parent itself is
 * not a link — its `to` is ignored).
 *
 *   SidebarItem::make('/admin/dashboard', 'Dashboard', LucideIcons::LayoutDashboard)->exact()
 *
 *   SidebarItem::make('', 'Patients', LucideIcons::Users)->children(
 *       SidebarItem::make('/admin/patients', 'All Patients', LucideIcons::Users),
 *       SidebarItem::make('/admin/patients/create', 'New Patient', LucideIcons::UserPlus),
 *   )
 */
class SidebarItem implements Arrayable, JsonSerializable {

    use SerializesToJson;

    /** @var SidebarItem[] */
    public array $children = [];

    /** @var array<string, mixed>|null this link's page descriptor (§9.6), when preloaded */
    public ?array $page = null;

    public function __construct(
        public string       $to,
        public string       $label,
        public ?LucideIcons $icon = null,
        public ?bool        $exact = null,
        public ?int         $badge = null,
    ) {
    }

    public static function make(string $to, string $label, ?LucideIcons $icon = null): self
    {
        return new self($to, $label, $icon);
    }

    /** Use exact-active matching (e.g. the overview / home link). */
    public function exact(bool $exact = true): self
    {
        $this->exact = $exact;
        return $this;
    }

    /** Set a count badge (unread, pending, …). */
    public function badge(int $count): self
    {
        $this->badge = $count;
        return $this;
    }

    /** Turn this item into a collapsible group with nested links. */
    public function children(SidebarItem ...$items): self
    {
        array_push($this->children, ...$items);
        return $this;
    }

    /** Append a single child. */
    public function child(SidebarItem $item): self
    {
        $this->children[] = $item;
        return $this;
    }

    public function toArray(): array
    {
        return array_filter([
            'to'       => $this->to,
            'label'    => $this->label,
            'icon'     => $this->icon?->value,
            'exact'    => $this->exact,
            'badge'    => $this->badge,
            'page'     => $this->page,
            'children' => $this->children
                ? array_map(fn (SidebarItem $c) => $c->toArray(), $this->children)
                : null,
        ], fn ($v) => $v !== null);
    }
}
