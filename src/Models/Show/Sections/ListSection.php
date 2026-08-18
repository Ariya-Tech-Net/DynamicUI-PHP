<?php

namespace AriyaTech\DynamicUI\Models\Show\Sections;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\enums\LucideIcons;
use JsonSerializable;

/**
 * A list of cards — e.g. a customer's addresses, each card showing its own
 * labelled values and buttons. For tabular data prefer {@see TableSection}.
 *
 *   ListSection::make(trans('customer::show.addresses'), LucideIcons::MapPin, trans('customer::show.no_addresses'))
 *       ->addMany($customer->addresses->map(fn ($a) => ListItem::make($a->receiver_name)
 *           ->add(ShowField::text(trans('customer::show.address'), $a->full_address))));
 */
class ListSection implements ShowSection, JsonSerializable {

    use SerializesToJson;

    /** @var ListItem[] */
    public array $items = [];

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

    public function add(ListItem $item): self
    {
        $this->items[] = $item;
        return $this;
    }

    public function addMany(iterable $items): self
    {
        foreach ($items as $item)
        {
            if ($item instanceof ListItem)
            {
                $this->items[] = $item;
            }
        }
        return $this;
    }

    public function toArray(): array
    {
        return array_filter([
            'type'      => 'list',
            'title'     => $this->title,
            'icon'      => LucideIcons::nameOf($this->icon),
            'emptyText' => $this->emptyText,
            'items'     => array_map(fn (ListItem $i) => $i->toArray(), $this->items),
        ], fn ($v) => $v !== null);
    }
}
