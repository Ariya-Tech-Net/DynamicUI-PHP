<?php

namespace AriyaTech\DynamicUI\Models\Dashboard;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * One row of a {@see CalendarWidget} — a doctor, a room, a vehicle
 * (NUXT_INTEGRATION.md §12.7).
 *
 * `color` is what ties the row, its availability bands and its event chips
 * together visually, so assign one per resource and keep it STABLE across
 * requests: a colour that changes between two polls makes the same doctor look
 * like a different one.
 */
class CalendarResource implements Arrayable, JsonSerializable {

    use SerializesToJson;

    /** A hex accent. Omit to let the frontend assign one from the brand palette. */
    public ?string $color = null;
    /** A secondary line under the name — a specialty, a capacity. */
    public ?string $hint = null;
    /** An avatar image URL (§6.0 src rules). */
    public ?string $avatar = null;
    public ?string $link = null;

    public function __construct(
        public int|string $id,
        public string     $name,
    ) {
    }

    public static function make(int|string $id, string $name): self
    {
        return new self($id, $name);
    }

    public function color(?string $hex): self
    {
        $this->color = $hex;
        return $this;
    }

    public function hint(?string $text): self
    {
        $this->hint = $text;
        return $this;
    }

    public function avatar(?string $url): self
    {
        $this->avatar = $url;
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
            'id'     => $this->id,
            'name'   => $this->name,
            'color'  => $this->color,
            'hint'   => $this->hint,
            'avatar' => $this->avatar,
            'link'   => $this->link,
        ], fn ($v) => $v !== null);
    }
}
