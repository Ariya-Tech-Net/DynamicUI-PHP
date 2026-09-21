<?php

namespace AriyaTech\DynamicUI\Models\Dashboard;

/**
 * A ranked list with a progress bar per row — a leaderboard (NUXT_INTEGRATION.md §12.4).
 *
 *   ListWidget::make()
 *       ->title('Top doctors')
 *       ->items(
 *           ListWidgetItem::make('Dr. Sara Ahmed', 42)->color('#3b82f6')->link('/doctors/1'),
 *           ListWidgetItem::make('Dr. Omar Khalil', 31),
 *       )
 *       ->third();
 *
 * The bar lengths are relative to the LARGEST value in the list, computed by the
 * frontend — send raw counts. Set {@see max()} only when the bars should be read
 * against a fixed ceiling (a quota, a capacity) rather than against each other,
 * which is a different chart even though it looks the same.
 */
class ListWidget extends DashboardWidget {

    /** @var ListWidgetItem[] */
    public array $items = [];
    /** Fixed bar denominator. Null ⇒ the largest item's value. */
    public int|float|null $max = null;

    public static function make(): self
    {
        return new self();
    }

    public function items(ListWidgetItem ...$items): self
    {
        array_push($this->items, ...$items);
        return $this;
    }

    /** Read the bars against a fixed ceiling instead of against each other. */
    public function max(int|float|null $max): self
    {
        $this->max = $max;
        return $this;
    }

    public function type(): string
    {
        return 'list';
    }

    protected function content(): array
    {
        return array_filter([
            'items' => array_map(fn (ListWidgetItem $i) => $i->toArray(), $this->items),
            'max'   => $this->max,
        ], fn ($v) => $v !== null);
    }
}
