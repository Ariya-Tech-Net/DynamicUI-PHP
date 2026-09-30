<?php

namespace AriyaTech\DynamicUI\Models\Show;

use AriyaTech\DynamicUI\enums\BadgeColor;
use AriyaTech\DynamicUI\enums\OnlineStatus;
use AriyaTech\DynamicUI\enums\ShowFieldType;
use Illuminate\Contracts\Support\Arrayable;

/**
 * A column definition for a {@see Sections\TableSection}: which row `key` to
 * read, its header `label`, and how to render the cell (`type`). Badge columns
 * carry a value → colour-pair map, exactly like a dynamic-table badge column.
 * A `money` column also carries a `currency` so the cell is rendered with it.
 * A column may set `emitName`: tapping the cell then emits that frontend event
 * carrying the row's raw value for this column, instead of only displaying it.
 */
class ShowColumn implements Arrayable {

    public function __construct(
        public string        $key,
        public string        $label,
        public ShowFieldType $type = ShowFieldType::Text,
        public ?string       $link = null,
        public ?array        $badgeColors = null,   // value => {background_color, text_color}
        public ?string       $emitName = null,       // tap ⇒ emit this event with the raw cell value
        public ?string       $currency = null,       // currency code for money cells
        public ?int          $max = null,            // star count for a rating cell
        public ?string       $statusKey = null,      // row key for a presence dot beside the cell
        public ?array        $statusLabels = null,   // status => label for that dot
    )
    {
        if ($this->type === ShowFieldType::Money && $this->currency === null)
        {
            $this->currency = config('app.currency', 'USD');
        }
    }

    public static function make(string $key, string $label, ShowFieldType $type = ShowFieldType::Text): self
    {
        return new self($key, $label, $type);
    }

    /**
     * A badge cell: each row value is coloured from the map.
     *
     * @param array<string, BadgeColor> $map value => BadgeColor
     */
    public static function badge(string $key, string $label, array $map = []): self
    {
        $column = new self($key, $label, ShowFieldType::Badge);
        $column->badgeColors = array_map(static fn(BadgeColor $color) => $color->toArray(), $map);
        return $column;
    }

    public static function link(string $key, string $label, string $href = ''): self
    {
        return new self($key, $label, ShowFieldType::Link, $href);
    }

    /** An image cell: each row value is an image URL rendered as a thumbnail. */
    public static function image(string $key, string $label): self
    {
        return new self($key, $label, ShowFieldType::Image);
    }

    /** A star-rating cell — each row value is a number, rendered as `$max` stars. */
    public static function rating(string $key, string $label, int $max = 5): self
    {
        $column = new self($key, $label, ShowFieldType::Rating);
        $column->max = $max;
        return $column;
    }

    /**
     * An actions cell. Each row's value under `$key` is a `ColumnAction[]` (e.g.
     * `[ColumnAction::deleteAction($id, 'review')]`) — the frontend renders them as
     * buttons and routes them through the page's action handler, so a
     * `deleteButtonClicked` action gets the shared confirm-modal + refresh, exactly
     * like a delete in a dynamic table.
     *
     * Without this the array fell through to the text renderer and printed raw JSON.
     */
    public static function actions(string $key = 'actions', string $label = ''): self
    {
        return new self($key, $label, ShowFieldType::Actions);
    }

    /**
     * Make the cell emit a frontend event (carrying its raw value) when tapped,
     * instead of only rendering it — mirrors {@see ShowAction::emit}.
     */
    public function emit(string $event): self
    {
        $this->emitName = $event;
        return $this;
    }

    /**
     * Put a presence dot before each cell, read from `$statusKey` on the row — an
     * {@see OnlineStatus} value or a boolean. The same add-on as
     * {@see \AriyaTech\DynamicUI\Models\Table\TableColumn::onlineStatus()}.
     *
     * @param array<string, string> $labels status => label, merged over the defaults
     */
    public function onlineStatus(string $statusKey, array $labels = []): self
    {
        $this->statusKey = $statusKey;
        $this->statusLabels = array_merge(OnlineStatus::labels(), $labels);
        return $this;
    }

    /** Override the currency shown for a money cell (defaults to the app currency). */
    public function currency(string $currency): self
    {
        $this->currency = $currency;
        return $this;
    }

    public function toArray(): array
    {
        return array_filter([
            'key'          => $this->key,
            'label'        => $this->label,
            'type'         => $this->type->value,
            'link'         => $this->link,
            'badge_colors' => $this->badgeColors,
            'emitName'     => $this->emitName,
            'currency'     => $this->currency,
            'max'          => $this->max,
            'status_key'    => $this->statusKey,
            'status_labels' => $this->statusLabels,
        ], fn($v) => $v !== null);
    }
}
