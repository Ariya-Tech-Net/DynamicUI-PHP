<?php

namespace AriyaTech\DynamicUI\Models\Dashboard;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\enums\LucideIcons;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * One row of a {@see ListWidget} (NUXT_INTEGRATION.md §12.4).
 *
 * Named `ListWidgetItem`, not `ListItem`, because
 * {@see \AriyaTech\DynamicUI\Models\Show\Sections\ListItem} already exists and is
 * a different thing — a show page's labelled row. Two `ListItem` imports in one
 * resolver is exactly the sort of collision that gets fixed with an alias and then
 * misread six months later.
 */
class ListWidgetItem implements Arrayable, JsonSerializable {

    use SerializesToJson;

    /** A Lucide name or an image URL — an avatar when it is an image (§6.0). */
    public LucideIcons|string|null $icon = null;
    /** A hex accent for this row's bar and avatar tint. */
    public ?string $color = null;
    public ?string $description = null;
    /** A pre-formatted figure shown instead of `value` (e.g. "$1,240"). */
    public ?string $display = null;
    public ?string $link = null;

    public function __construct(
        public string    $label,
        public int|float $value,
    ) {
    }

    public static function make(string $label, int|float $value): self
    {
        return new self($label, $value);
    }

    public function icon(LucideIcons|string|null $icon): self
    {
        $this->icon = $icon;
        return $this;
    }

    public function color(?string $hex): self
    {
        $this->color = $hex;
        return $this;
    }

    public function description(?string $text): self
    {
        $this->description = $text;
        return $this;
    }

    /**
     * What to PRINT next to the bar, when it differs from what the bar measures.
     *
     * The bar length comes from `value` either way — so a revenue row can show
     * "$1,240" while still being drawn against the other rows' raw numbers, which
     * a pre-formatted string in `value` could not do.
     */
    public function display(?string $text): self
    {
        $this->display = $text;
        return $this;
    }

    public function link(?string $url): self
    {
        $this->link = $url;
        return $this;
    }

    public function toArray(): array
    {
        return array_filter([
            'label'       => $this->label,
            'value'       => $this->value,
            'display'     => $this->display,
            'description' => $this->description,
            'icon'        => $this->icon instanceof LucideIcons ? $this->icon->value : $this->icon,
            'color'       => $this->color,
            'link'        => $this->link,
        ], fn ($v) => $v !== null);
    }
}
