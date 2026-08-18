<?php

namespace AriyaTech\DynamicUI\Models\Show\Sections;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\enums\LucideIcons;
use AriyaTech\DynamicUI\Models\Show\ShowField;
use JsonSerializable;

/**
 * A titled grid of labelled values — the classic "details" panel
 * (name, email, phone, …). `columns` is a layout hint for the grid width.
 *
 *   KeyValueSection::make(trans('customer::show.contact'), LucideIcons::User)
 *       ->add(ShowField::text(trans('customer::show.name'), $c->name)->icon(LucideIcons::User))
 *       ->add(ShowField::email(trans('customer::show.email'), $c->email)->icon(LucideIcons::Mail));
 */
class KeyValueSection implements ShowSection, JsonSerializable {

    use SerializesToJson;

    /** @var ShowField[] */
    public array $fields = [];

    public function __construct(
        public ?string                 $title = null,
        // A Lucide name, or an image URL the frontend renders as an <img> (§6).
        public LucideIcons|string|null $icon = null,
        public int                     $columns = 2,
    ) {
    }

    public static function make(?string $title = null, LucideIcons|string|null $icon = null, int $columns = 2): self
    {
        return new self($title, $icon, $columns);
    }

    public function add(ShowField $field): self
    {
        $this->fields[] = $field;
        return $this;
    }

    /** Add many fields at once; nulls are skipped (so you can inline conditionals). */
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

    public function toArray(): array
    {
        return array_filter([
            'type'    => 'key_value',
            'title'   => $this->title,
            'icon'    => LucideIcons::nameOf($this->icon),
            'columns' => $this->columns,
            'fields'  => array_map(fn (ShowField $f) => $f->toArray(), $this->fields),
        ], fn ($v) => $v !== null);
    }
}
