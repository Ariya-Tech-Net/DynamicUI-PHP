<?php

namespace AriyaTech\DynamicUI\Models\Dashboard;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\enums\BadgeColor;
use AriyaTech\DynamicUI\enums\LucideIcons;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * One figure at the top of a dashboard — the KPI tiles (NUXT_INTEGRATION.md §12.1).
 *
 *   StatCard::make('appointments_today', trans('dashboard.today'), $todayCount)
 *       ->icon(LucideIcons::CalendarClock)
 *       ->color(BadgeColor::Blue)
 *       ->trend(12.5)
 *       ->sparkline([4, 6, 5, 9, 8, 12, 14])
 *       ->link('/appointments');
 *
 * `$value` is deliberately `int|float|string`: a count is a number the frontend
 * localises itself, but a figure the SERVER formatted (a currency total in the
 * tenant's locale, "1.2k") has to survive as the string it already is. Sending a
 * pre-formatted string turns off the frontend's own number formatting for that
 * card — which is the point, and the reason `prefix`/`suffix` exist for the cases
 * where you want the number formatted AND decorated.
 */
class StatCard implements Arrayable, JsonSerializable {

    use SerializesToJson;

    /** A Lucide name, or an image URL the frontend renders as an <img> (§6.0). */
    public LucideIcons|string|null $icon = null;
    /**
     * The tile's accent hue. {@see BadgeColor} is reused rather than duplicated —
     * it is already the package's curated, accessible hue list, and a second enum
     * with the same sixteen cases would only be able to drift from it.
     */
    public ?BadgeColor $color = null;
    /** Signed % change against the previous period; the SIGN drives up/down styling. */
    public int|float|null $trend = null;
    public ?string $trendLabel = null;
    /** @var array<int, int|float> small trend buckets, drawn as a mini area chart */
    public array $sparkline = [];
    /** Makes the whole tile a link. */
    public ?string $link = null;
    public ?string $prefix = null;
    public ?string $suffix = null;

    public function __construct(
        public string           $key,
        public string           $label,
        public int|float|string $value,
    ) {
    }

    public static function make(string $key, string $label, int|float|string $value): self
    {
        return new self($key, $label, $value);
    }

    public function icon(LucideIcons|string|null $icon): self
    {
        $this->icon = $icon;
        return $this;
    }

    public function color(?BadgeColor $color): self
    {
        $this->color = $color;
        return $this;
    }

    /**
     * The period-over-period change, as a signed percentage (`12.5`, `-3`).
     *
     * Send the SIGNED number, not an absolute one with a direction flag: the
     * frontend derives the arrow and the red/green from the sign, so `-3` and
     * `3` are two different cards while `3` plus a separate "down" would be a
     * second source of truth that can contradict the number next to it.
     */
    public function trend(int|float|null $percent, ?string $label = null): self
    {
        $this->trend      = $percent;
        $this->trendLabel = $label;
        return $this;
    }

    /** @param array<int, int|float> $values */
    public function sparkline(array $values): self
    {
        $this->sparkline = array_values($values);
        return $this;
    }

    public function link(?string $url): self
    {
        $this->link = $url;
        return $this;
    }

    /** Decoration around a value the FRONTEND formats (`'$'`, `' kg'`). */
    public function affix(?string $prefix, ?string $suffix = null): self
    {
        $this->prefix = $prefix;
        $this->suffix = $suffix;
        return $this;
    }

    public function toArray(): array
    {
        return array_filter([
            'key'        => $this->key,
            'label'      => $this->label,
            'value'      => $this->value,
            'icon'       => $this->icon instanceof LucideIcons ? $this->icon->value : $this->icon,
            'color'      => $this->color?->value,
            'trend'      => $this->trend,
            'trendLabel' => $this->trendLabel,
            'sparkline'  => $this->sparkline ?: null,
            'link'       => $this->link,
            'prefix'     => $this->prefix,
            'suffix'     => $this->suffix,
            // `!== null`, never bare array_filter(): a stat card whose value is `0`
            // is the most ordinary card there is, and a bare filter would delete the
            // very key the tile exists to show. Same for a `trend` of exactly 0.
        ], fn ($v) => $v !== null);
    }
}
