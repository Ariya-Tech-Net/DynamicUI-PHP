<?php

namespace AriyaTech\DynamicUI\Models\Dashboard;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\enums\LucideIcons;
use AriyaTech\DynamicUI\enums\WidgetWidth;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * The chrome every dashboard widget shares — the card around the content
 * (NUXT_INTEGRATION.md §12.2).
 *
 * Subclasses supply `type` and the payload under it; everything here is the frame
 * the frontend draws identically for all of them, so a chart, a leaderboard and a
 * block of server markup line up on the same grid and carry the same header.
 *
 * `toArray()` is FINAL-shaped on purpose: subclasses fill {@see content()} rather
 * than overriding `toArray()`, so a new widget type cannot accidentally drop the
 * `width` or the title and land as a full-width untitled card.
 */
abstract class DashboardWidget implements Arrayable, JsonSerializable {

    use SerializesToJson;

    public ?string $title = null;
    public ?string $subtitle = null;
    /** A Lucide name, or an image URL the frontend renders as an <img> (§6.0). */
    public LucideIcons|string|null $icon = null;
    /**
     * A named fraction, or a raw column count 1-12 (see {@see columns()}).
     *
     * Union-typed rather than two properties: it is ONE slot in the payload, and
     * two would let a widget carry a fraction and a count that disagree.
     */
    public WidgetWidth|int $width = WidgetWidth::Full;
    /** Makes the whole card's header a link — a "view all" affordance. */
    public ?string $link = null;
    public ?string $linkLabel = null;
    /** Extra server data the host reads; ignored by the library's renderers. */
    public array $meta = [];

    /** The discriminator the frontend switches on. */
    abstract public function type(): string;

    /** The type-specific payload, merged into the widget object. */
    abstract protected function content(): array;

    public function title(?string $title): static
    {
        $this->title = $title;
        return $this;
    }

    public function subtitle(?string $subtitle): static
    {
        $this->subtitle = $subtitle;
        return $this;
    }

    public function icon(LucideIcons|string|null $icon): static
    {
        $this->icon = $icon;
        return $this;
    }

    /** How much of the 12-column grid this widget takes on a large screen. */
    public function width(WidgetWidth $width): static
    {
        $this->width = $width;
        return $this;
    }

    /**
     * An explicit column count out of 12, for a split the six fractions cannot
     * express — a 5/7 row, or three 4s with a 12 above them.
     *
     * Named `span()`, not `columns()`: {@see TableWidget::columns()} is the
     * table's COLUMN LIST, and one name meaning "how wide is this card" on five
     * widgets and "what is in this table" on the sixth is the kind of overload
     * that is only ever discovered by a fatal.
     *
     * CLAMPED to 1-12 rather than validated, because the failure is silent at
     * the other end: the frontend maps a count to a literal Tailwind class, and
     * a `0` or a `13` has no class, so the widget would fall back to full width
     * and quietly break the row it was supposed to share. A clamp is wrong in a
     * visible way; a missing class is wrong in an invisible one.
     */
    public function span(int $columns): static
    {
        $this->width = max(1, min(12, $columns));
        return $this;
    }

    public function half(): static
    {
        return $this->width(WidgetWidth::Half);
    }

    public function third(): static
    {
        return $this->width(WidgetWidth::Third);
    }

    public function twoThirds(): static
    {
        return $this->width(WidgetWidth::TwoThirds);
    }

    /** A "view all" link in the widget's header. */
    public function link(?string $url, ?string $label = null): static
    {
        $this->link      = $url;
        $this->linkLabel = $label;
        return $this;
    }

    public function meta(array $meta): static
    {
        $this->meta = array_merge($this->meta, $meta);
        return $this;
    }

    public function toArray(): array
    {
        // `!== null`, never bare array_filter(): a widget legitimately carries `0`
        // and `false` in its content, and a bare filter would delete them. See the
        // falsy-value rule in CLAUDE.md.
        $frame = array_filter([
            'type'      => $this->type(),
            'title'     => $this->title,
            'subtitle'  => $this->subtitle,
            'icon'      => $this->icon instanceof LucideIcons ? $this->icon->value : $this->icon,
            // An enum serialises to its name, an int to itself — the frontend
            // accepts either and decides the span from whichever it got.
            'width'     => $this->width instanceof WidgetWidth ? $this->width->value : $this->width,
            'link'      => $this->link,
            'linkLabel' => $this->linkLabel,
            'meta'      => $this->meta ?: null,
        ], fn ($v) => $v !== null);

        // The frame wins on a key collision. A widget's own payload should never
        // define `type` or `width`, and letting it would make the grid depend on
        // which subclass happened to be written last.
        return array_merge($this->content(), $frame);
    }
}
