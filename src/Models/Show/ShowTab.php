<?php

namespace AriyaTech\DynamicUI\Models\Show;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\enums\LucideIcons;
use AriyaTech\DynamicUI\Models\Show\Sections\ShowSection;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * One tab on a {@see DynamicShow}: a keyed, labelled, optionally icon'd group of
 * sections, with an optional `count` badge (e.g. the number of orders).
 */
class ShowTab implements Arrayable, JsonSerializable {

    use SerializesToJson;

    /** @var ShowSection[] */
    public array $sections = [];

    public function __construct(
        public string                  $key,
        public string                  $label,
        // A Lucide name, or an image URL the frontend renders as an <img> (§6).
        public LucideIcons|string|null $icon = null,
        public ?int                    $count = null,
    ) {
    }

    public static function make(string $key, string $label, LucideIcons|string|null $icon = null, ?int $count = null): self
    {
        return new self($key, $label, $icon, $count);
    }

    /** Set the small count badge shown on the tab header. */
    public function count(?int $count): self
    {
        $this->count = $count;
        return $this;
    }

    public function add(ShowSection $section): self
    {
        $this->sections[] = $section;
        return $this;
    }

    public function addMany(iterable $sections): self
    {
        foreach ($sections as $section)
        {
            if ($section instanceof ShowSection)
            {
                $this->sections[] = $section;
            }
        }
        return $this;
    }

    public function toArray(): array
    {
        return array_filter([
            'key'      => $this->key,
            'label'    => $this->label,
            'icon'     => LucideIcons::nameOf($this->icon),
            'count'    => $this->count,
            'sections' => array_map(fn (ShowSection $s) => $s->toArray(), $this->sections),
        ], fn ($v) => $v !== null);
    }
}
