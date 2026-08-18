<?php

namespace AriyaTech\DynamicUI\Models\Show\Sections;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\enums\LucideIcons;
use AriyaTech\DynamicUI\Models\Show\ShowAction;
use AriyaTech\DynamicUI\Models\Show\ShowColumn;
use JsonSerializable;

/**
 * A static data table inside a tab — e.g. an order's line items. Unlike the
 * searchable {@see \AriyaTech\DynamicUI\Models\Table\DynamicTable}, this carries its
 * rows inline (no filtering/paging). Each row is an assoc array keyed by column
 * `key`; for a badge column the cell value is coloured from the column's map.
 *
 *   TableSection::make(trans('orders::show.items'), LucideIcons::ShoppingCart)
 *       ->columns([
 *           ShowColumn::make('product', trans('orders::show.product')),
 *           ShowColumn::make('qty', trans('orders::show.qty'), ShowFieldType::Number),
 *           ShowColumn::make('unit_price', trans('orders::show.unit_price'), ShowFieldType::Money),
 *       ])
 *       ->rows($order->products->map(fn ($p) => [...])->all());
 */
class TableSection implements ShowSection, JsonSerializable {

    use SerializesToJson;

    /**
     * Reserved row key: a hex colour ('#rgb' or '#rrggbb') that tints THAT row's
     * background in the rendered table. Absent (or not a valid hex) → the row keeps
     * the default surface. Set it via {@see row()}'s `$color` argument, or include
     * the key yourself when building rows in bulk with {@see rows()}.
     */
    public const ROW_COLOR_KEY = '_row_color';

    /** @var ShowColumn[] */
    public array $columns = [];
    /** @var array<int, array<string, mixed>> */
    public array $rows = [];
    /** @var ShowAction[] */
    public array $actions = [];

    public function __construct(
        public ?string                 $title = null,
        // A Lucide name, or an image URL the frontend renders as an <img> (§6).
        public LucideIcons|string|null $icon = null,
        public ?string                 $emptyText = null,
    ) {
    }

    public static function make(?string $title = null, LucideIcons|string|null $icon = null, ?string $emptyText = null): self
    {
        return new self($title, $icon, $emptyText);
    }

    /** @param ShowColumn[] $columns */
    public function columns(array $columns): self
    {
        foreach ($columns as $column)
        {
            if ($column instanceof ShowColumn)
            {
                $this->columns[] = $column;
            }
        }
        return $this;
    }

    /** @param array<int, array<string, mixed>> $rows assoc arrays keyed by column key */
    public function rows(array $rows): self
    {
        $this->rows = array_values($rows);
        return $this;
    }

    /**
     * Append one row. Pass a hex `$color` (e.g. '#fef2f2') to tint that row's
     * background; omit it (or pass null) to keep the default surface. The colour
     * rides on the reserved {@see ROW_COLOR_KEY} the frontend reads.
     */
    public function row(array $row, ?string $color = null): self
    {
        if ($color !== null)
        {
            $row[self::ROW_COLOR_KEY] = $color;
        }
        $this->rows[] = $row;
        return $this;
    }

    public function action(ShowAction $action): self
    {
        $this->actions[] = $action;
        return $this;
    }

    public function toArray(): array
    {
        return array_filter([
            'type'      => 'table',
            'title'     => $this->title,
            'icon'      => LucideIcons::nameOf($this->icon),
            'emptyText' => $this->emptyText,
            'columns'   => array_map(fn (ShowColumn $c) => $c->toArray(), $this->columns),
            'rows'      => $this->rows,
            'actions'   => $this->actions ? array_map(fn (ShowAction $a) => $a->toArray(), $this->actions) : null,
        ], fn ($v) => $v !== null);
    }
}
