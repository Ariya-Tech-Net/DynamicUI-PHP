<?php

namespace AriyaTech\DynamicUI\Models\Show\Sections;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\enums\LucideIcons;
use AriyaTech\DynamicUI\Models\Show\ShowAction;
use AriyaTech\DynamicUI\Models\Show\ShowField;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * One card/row inside a {@see ListSection}: a title + optional subtitle/icon,
 * an optional set of {@see ShowField}s, and optional per-item {@see ShowAction}s.
 */
class ListItem implements Arrayable, JsonSerializable {

    use SerializesToJson;

    /** @var ShowField[] */
    public array $fields = [];
    /** @var ShowAction[] */
    public array $actions = [];

    public function __construct(
        public ?string                 $title = null,
        public ?string                 $subtitle = null,
        // A Lucide name, or an image URL the frontend renders as an <img> (§6).
        public LucideIcons|string|null $icon = null,
    ) {
    }

    public static function make(?string $title = null, ?string $subtitle = null, LucideIcons|string|null $icon = null): self
    {
        return new self($title, $subtitle, $icon);
    }

    public function add(ShowField $field): self
    {
        $this->fields[] = $field;
        return $this;
    }

    public function addMany(iterable $fields): self
    {
        foreach ($fields as $field)
        {
            if ($field instanceof ShowField)
            {
                $this->fields[] = $field;
            }
        }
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
            'title'    => $this->title,
            'subtitle' => $this->subtitle,
            'icon'     => LucideIcons::nameOf($this->icon),
            'fields'   => $this->fields ? array_map(fn (ShowField $f) => $f->toArray(), $this->fields) : null,
            'actions'  => $this->actions ? array_map(fn (ShowAction $a) => $a->toArray(), $this->actions) : null,
        ], fn ($v) => $v !== null);
    }
}
