<?php

namespace AriyaTech\DynamicUI\Models\Show;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\enums\BadgeColor;
use AriyaTech\DynamicUI\enums\LucideIcons;
use AriyaTech\DynamicUI\enums\OnlineStatus;
use AriyaTech\DynamicUI\enums\ShowFieldType;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * One labelled value on a detail page — the building block of a
 * {@see Sections\KeyValueSection} (and of list-item field lists). Carries an
 * optional Lucide icon, a render `type`, and (for badges) a colour pair.
 *
 *   ShowField::text(trans('customer::show.email'), $customer->email)->icon(LucideIcons::Mail)
 *   ShowField::money(trans('orders::show.total'), $order->final_amount)
 *   ShowField::badge(trans('orders::show.status'), $order->status, BadgeColor::Green)
 */
class ShowField implements Arrayable, JsonSerializable {

    use SerializesToJson;

    public function __construct(
        public string                  $label,
        public mixed                   $value = null,
        public ShowFieldType           $type = ShowFieldType::Text,
        // A Lucide name, or an image URL the frontend renders as an <img> (§6).
        public LucideIcons|string|null $icon = null,
        public ?array                  $badge = null,   // {background_color, text_color} when type = badge
        public ?string                 $href = null,    // target when type = link
        public ?int                    $colSpan = 1,
        public ?string                 $currency = null, // currency code when type = money
        public ?int                    $max = null,      // star count when type = rating
        public ?string                 $status = null,       // presence dot beside the value ({@see onlineStatus()})
        public ?array                  $statusLabels = null, // status => label for that dot
    )
    {
    }

    // ---------------------------------------------------------------------
    // Factories — one per render type.
    // ---------------------------------------------------------------------

    public static function text(string $label, mixed $value): self
    {
        return new self($label, $value, ShowFieldType::Text);
    }

    public static function number(string $label, mixed $value): self
    {
        return new self($label, $value, ShowFieldType::Number);
    }

    public static function money(string $label, mixed $value, ?string $currency = null): self
    {
        return new self($label, $value, ShowFieldType::Money, currency: $currency ?? config('app.currency', 'USD'));
    }

    public static function boolean(string $label, mixed $value): self
    {
        return new self($label, (bool)$value, ShowFieldType::Boolean);
    }

    public static function date(string $label, mixed $value): self
    {
        return new self($label, $value, ShowFieldType::Date);
    }

    public static function dateTime(string $label, mixed $value): self
    {
        return new self($label, $value, ShowFieldType::DateTime);
    }

    public static function email(string $label, mixed $value): self
    {
        return new self($label, $value, ShowFieldType::Email);
    }

    public static function phone(string $label, mixed $value): self
    {
        return new self($label, $value, ShowFieldType::Phone);
    }

    public static function image(string $label, mixed $value): self
    {
        return new self($label, $value, ShowFieldType::Image);
    }

    public static function color(string $label, mixed $value): self
    {
        return new self($label, $value, ShowFieldType::Color);
    }

    /**
     * A star rating — `$value` filled stars out of `$max`, halves included
     * (4.5 renders as four and a half). Read-only; the editable counterpart is
     * the `rating` form input.
     */
    public static function rating(string $label, mixed $value, int $max = 5): self
    {
        return new self($label, $value, ShowFieldType::Rating, max: $max);
    }

    public static function tags(string $label, array $values): self
    {
        return new self($label, array_values($values), ShowFieldType::Tags);
    }

    /** Render `value` as trusted HTML — the read-only counterpart of a `textEditor` field. */
    public static function html(string $label, mixed $value): self
    {
        return new self($label, $value, ShowFieldType::Html);
    }

    public static function link(string $label, mixed $value, ?string $href): self
    {
        if (!$href)
        {
            return new self(label: '--', value: $value, type: ShowFieldType::Text, href: $href);
        }
        return new self(label: $label, value: $value, type: ShowFieldType::Link, href: $href);
    }

    /**
     * A read-only map pin at `lat`/`lng`. The value is `{ lat, lng }` (or null
     * when either coordinate is missing, so the frontend can hide the map).
     */
    public static function map(string $label, int|float|string|null $lat, int|float|string|null $lng): self
    {
        $value = ($lat !== null && $lng !== null)
            ? ['lat' => (float)$lat, 'lng' => (float)$lng]
            : null;

        return new self(label: $label, value: $value, type: ShowFieldType::Map);
    }

    public static function badge(string $label, mixed $value, BadgeColor $color = BadgeColor::Gray): self
    {
        return new self(label: $label, value: $value, type: ShowFieldType::Badge, badge: $color->toArray());
    }

    // ---------------------------------------------------------------------
    // Fluent tweaks.
    // ---------------------------------------------------------------------

    public function icon(LucideIcons|string|null $icon): self
    {
        $this->icon = $icon;
        return $this;
    }

    public function href(string $href): self
    {
        $this->href = $href;
        return $this;
    }

    /**
     * Put a presence dot before this field's value — pinging green (online), yellow
     * (away) or red (busy), or still gray (offline):
     *
     *   ShowField::text(trans('admin::show.name'), $user->name)->onlineStatus($user->is_online)
     *
     * `$status` is an {@see OnlineStatus}, its value, or a boolean; it is normalised
     * here so the payload always carries one of the four.
     *
     * @param array<string, string> $labels status => label, merged over the defaults
     */
    public function onlineStatus(mixed $status, array $labels = []): self
    {
        $this->status = OnlineStatus::fromValue($status)->value;
        $this->statusLabels = array_merge(OnlineStatus::labels(), $labels);
        return $this;
    }

    public function colSpan(int $colSpan): self
    {
        $this->colSpan = $colSpan;
        return $this;
    }

    /** Override the currency shown for a money field (defaults to the app currency). */
    public function currency(string $currency): self
    {
        $this->currency = $currency;
        return $this;
    }

    public function badgeColor(BadgeColor $color): self
    {
        $this->type = ShowFieldType::Badge;
        $this->badge = $color->toArray();
        return $this;
    }

    public function toArray(): array
    {
        return array_filter([
            'label'    => $this->label,
            'value'    => $this->value,
            'type'     => $this->type->value,
            'icon'     => LucideIcons::nameOf($this->icon),
            'badge'    => $this->badge,
            'href'     => $this->href,
            'colSpan'  => $this->colSpan,
            'currency' => $this->currency,
            'status'   => $this->status,
            'status_labels' => $this->statusLabels,
        ], fn($v) => $v !== null);
    }
}
