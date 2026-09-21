<?php

namespace AriyaTech\DynamicUI\Models\Dashboard;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\enums\LucideIcons;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * A whole DASHBOARD — the KPI tiles and the widget grid under them
 * (NUXT_INTEGRATION.md §12).
 *
 * The one screen every panel has and the one screen every panel used to
 * hand-write. A dashboard is not a table, a form or a detail page, so before
 * this it fell outside the contract entirely: each host built its own page, its
 * own chart components and its own response shape, and none of it was reusable
 * by the next app. This makes it the same kind of object as the rest — the
 * backend describes it, the frontend renders it, and adding a chart is a backend
 * change.
 *
 *   DynamicDashboard::make(trans('dashboard.title'))
 *       ->greeting(trans('dashboard.welcome', ['name' => $user->name]))
 *       ->stats(
 *           StatCard::make('today', trans('dashboard.today'), $today)
 *               ->icon(LucideIcons::CalendarClock)->color(BadgeColor::Blue)->trend(12.5),
 *           StatCard::make('patients', trans('dashboard.patients'), $patients)
 *               ->icon(LucideIcons::Users)->color(BadgeColor::Green),
 *       )
 *       ->widgets(
 *           ChartWidget::area($months)->title('Revenue')
 *               ->series(ChartSeries::make('2026', $revenue))->twoThirds(),
 *           ChartWidget::donut()->title('By status')->slices(...$statuses)->third(),
 *       )
 *       ->refreshEvery(30);
 *
 * Serve it as a §10 dynamic page (`DynamicPage::dashboard($dashboard)`), or
 * straight from a controller as `['dashboard' => $dashboard]` for a host that
 * routes its own dashboard page.
 *
 * ── Live data ───────────────────────────────────────────────────────────────
 * {@see refreshEvery()} makes the frontend re-request the page on an interval
 * (paused while the tab is hidden, and fired immediately when the tab regains
 * focus). Send it for anything an operator watches — a booking count is stale
 * the moment it renders — and leave it off for a report, where a figure that
 * moves under the reader is a nuisance rather than a feature.
 */
class DynamicDashboard implements Arrayable, JsonSerializable {

    use SerializesToJson;

    public ?string $description = null;
    /** A personal line under the title ("Welcome back, Sara"). */
    public ?string $greeting = null;
    /** A Lucide name, or an image URL the frontend renders as an <img> (§6.0). */
    public LucideIcons|string|null $icon = null;
    /** @var StatCard[] */
    public array $stats = [];
    /** @var DashboardWidget[] */
    public array $widgets = [];
    /** Seconds between automatic refreshes. Null ⇒ no polling. */
    public ?int $refreshInterval = null;
    /**
     * Where a refresh re-requests from. Null ⇒ the frontend re-resolves the page
     * it is already on, which is what a §10 dashboard wants: the descriptor
     * carries the figures, so there is nothing else to ask. Set it only for a
     * host-routed dashboard whose data lives at its own endpoint.
     */
    public ?string $dataUrl = null;
    /** Extra server data the host reads; ignored by the library's renderers. */
    public array $meta = [];

    public function __construct(
        public ?string $title = null,
    ) {
    }

    public static function make(?string $title = null): self
    {
        return new self($title);
    }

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

    public function greeting(?string $greeting): self
    {
        $this->greeting = $greeting;
        return $this;
    }

    public function icon(LucideIcons|string|null $icon): self
    {
        $this->icon = $icon;
        return $this;
    }

    public function stats(StatCard ...$stats): self
    {
        array_push($this->stats, ...$stats);
        return $this;
    }

    public function widgets(DashboardWidget ...$widgets): self
    {
        array_push($this->widgets, ...$widgets);
        return $this;
    }

    /** Re-request every `$seconds`. Pass null to turn polling off. */
    public function refreshEvery(?int $seconds): self
    {
        $this->refreshInterval = $seconds;
        return $this;
    }

    public function dataUrl(?string $url): self
    {
        $this->dataUrl = $url;
        return $this;
    }

    public function meta(array $meta): self
    {
        $this->meta = array_merge($this->meta, $meta);
        return $this;
    }

    public function toArray(): array
    {
        return array_filter([
            'title'           => $this->title,
            'description'     => $this->description,
            'greeting'        => $this->greeting,
            'icon'            => $this->icon instanceof LucideIcons ? $this->icon->value : $this->icon,
            // Both lists are emitted even when empty, so a dashboard that is still
            // being built renders its own empty state instead of looking like a
            // response the frontend failed to parse.
            'stats'           => array_map(fn (StatCard $s) => $s->toArray(), $this->stats),
            'widgets'         => array_map(fn (DashboardWidget $w) => $w->toArray(), $this->widgets),
            'refreshInterval' => $this->refreshInterval,
            'dataUrl'         => $this->dataUrl,
            'meta'            => $this->meta ?: null,
            // `!== null`, never bare array_filter(): `refreshInterval` of 0 is a
            // meaningful "never", and the two lists above must survive being empty.
        ], fn ($v) => $v !== null);
    }
}
