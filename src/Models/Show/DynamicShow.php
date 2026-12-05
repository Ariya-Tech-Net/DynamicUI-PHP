<?php

namespace AriyaTech\DynamicUI\Models\Show;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\enums\LucideIcons;
use AriyaTech\DynamicUI\enums\OnlineStatus;
use AriyaTech\DynamicUI\Models\Show\Sections\KeyValueSection;
use AriyaTech\DynamicUI\Models\Show\Sections\ShowSection;
use AriyaTech\DynamicUI\Support\DevMode;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * A complete dynamic **show** (detail) page — the read-only counterpart of
 * {@see \AriyaTech\DynamicUI\Models\Form\DynamicForm}. It has a title, optional
 * top-level action buttons, and a set of {@see ShowTab}s; each tab holds
 * {@see Sections\ShowSection}s (key/value panels, lists, tables).
 *
 * Tabbed (customer):
 *
 *   DynamicShow::make($customer->name, trans('customer::show.customer'), LucideIcons::User)
 *       ->action(ShowAction::link(trans('common.edit'), route('nuxt_admin.customer.edit', $customer), LucideIcons::Pen))
 *       ->tab(ShowTab::make('overview', trans('customer::show.overview'), LucideIcons::User)->add($contactSection))
 *       ->tab(ShowTab::make('orders', trans('customer::show.orders'), LucideIcons::ShoppingCart, $customer->orders_count)->add($ordersTable));
 *
 * Single-page (coupon) — `section()` drops sections into one implicit tab:
 *
 *   DynamicShow::make($coupon->code, trans('orders::show.coupon'), LucideIcons::Ticket)
 *       ->section($detailsSection);
 */
class DynamicShow implements Arrayable, JsonSerializable {

    use SerializesToJson;

    /** @var ShowAction[] */
    public array $actions = [];
    /** @var ShowTab[] */
    public array $tabs = [];

    private ?ShowTab $defaultTab = null;

    /** Presence shown on the header avatar ({@see onlineStatus()}). */
    private ?string $status = null;

    /** Seconds between automatic re-fetches of the page (§6.8); null = none. */
    private ?int $refreshInterval = null;

    /** @var array<string, string>|null */
    private ?array $statusLabels = null;

    public function __construct(
        public string                  $title,
        public ?string                 $subtitle = null,
        // A Lucide name, or an image URL the frontend renders as an <img> (§6).
        public LucideIcons|string|null $icon = null,
        // A hex colour or image URL painted behind the page (§6.7).
        public ?string                 $background = null,
    ) {
    }

    public static function make(string $title, ?string $subtitle = null, LucideIcons|string|null $icon = null): self
    {
        return new self($title, $subtitle, $icon);
    }

    /**
     * A backdrop for this page: a hex colour (`#0f172a`, `#fff`) or an image URL
     * under the same rules an icon uses — absolute `http(s)`, a base64
     * `data:image/…`, or a root-relative path. The frontend VALIDATES it before it
     * reaches the style attribute and ignores anything else, so an unrecognised
     * value degrades to the default surface rather than breaking the page.
     */
    /**
     * Re-fetch this page every `$seconds` while it is open and visible (§6.8) — for
     * a record whose state is still changing (a job running, a post publishing).
     * Send it only while that is so: the next fetch without it stops the polling.
     * The frontend never polls faster than every 5 seconds.
     */
    public function refreshInterval(?int $seconds): self
    {
        $this->refreshInterval = $seconds && $seconds > 0 ? $seconds : null;
        return $this;
    }

    public function background(?string $background): self
    {
        $this->background = $background;
        return $this;
    }

    /**
     * A presence dot on the header avatar (or beside the title when the page has no
     * `icon`) — the person this page is about, online or not:
     *
     *   DynamicShow::make($user->name, icon: $user->photo_url)->onlineStatus($user->is_online)
     *
     * `$status` is an {@see OnlineStatus}, its value, or a boolean.
     *
     * @param array<string, string> $labels status => label, merged over the defaults
     */
    public function onlineStatus(mixed $status, array $labels = []): self
    {
        $this->status = OnlineStatus::fromValue($status)->value;
        $this->statusLabels = array_merge(OnlineStatus::labels(), $labels);
        return $this;
    }

    public function action(ShowAction $action): self
    {
        $this->actions[] = $action;
        return $this;
    }

    /** @param ShowAction[] $actions */
    public function actions(array $actions): self
    {
        foreach ($actions as $action)
        {
            if ($action instanceof ShowAction)
            {
                $this->actions[] = $action;
            }
        }
        return $this;
    }

    public function tab(ShowTab $tab): self
    {
        $this->tabs[] = $tab;
        return $this;
    }

    public function addMany(iterable $tabs): self
    {
        foreach ($tabs as $tab)
        {
            if ($tab instanceof ShowTab)
            {
                $this->tabs[] = $tab;
            }
        }
        return $this;
    }

    /**
     * Convenience for pages that don't need tabs: append a section to a single
     * implicit "overview" tab. The frontend renders a one-tab show without a tab
     * bar. Don't mix with explicit {@see tab()} calls on the same page.
     */
    public function section(ShowSection $section): self
    {
        if ($this->defaultTab === null)
        {
            $this->defaultTab = ShowTab::make('overview', trans('common.overview'));
            $this->tabs[] = $this->defaultTab;
        }
        $this->defaultTab->add($section);
        return $this;
    }

    public function toArray(): array
    {
        if (DevMode::isActive())
        {
            $fields = [];
            foreach ($this->tabs as $tab)
            {
                foreach ($tab->sections as $section)
                {
                    if ($section instanceof KeyValueSection)
                    {
                        foreach ($section->fields as $field)
                        {
                            $fields[] = ['name' => $field->label, 'value' => $field->value, 'type' => $field->type->value];
                        }
                    }
                }
            }
            return $fields;
        }

        return array_filter([
            'title'    => $this->title,
            'subtitle' => $this->subtitle,
            'icon'     => LucideIcons::nameOf($this->icon),
            'background' => $this->background,
            'status'   => $this->status,
            'status_labels' => $this->statusLabels,
            'refreshInterval' => $this->refreshInterval,
            'actions'  => $this->actions ? array_map(fn (ShowAction $a) => $a->toArray(), $this->actions) : null,
            'tabs'     => array_map(fn (ShowTab $t) => $t->toArray(), $this->tabs),
        ], fn ($v) => $v !== null);
    }
}
