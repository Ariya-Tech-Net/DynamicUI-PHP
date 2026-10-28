<?php

namespace AriyaTech\DynamicUI\Support\Tickets;

use AriyaTech\DynamicUI\enums\BadgeColor;
use AriyaTech\DynamicUI\Models\Form\SelectInputValue;
use AriyaTech\DynamicUI\Models\Ticket\Ticket;
use Illuminate\Support\Str;

/**
 * The vocabularies a ticket is described in: statuses (fixed, the workflow),
 * priorities and categories (configured). One place for their labels and
 * colours, so the agent table, the owner's list, the thread header and the
 * frontend's `meta` all say the same thing.
 *
 * Labels come from `dynamic-ui::tickets.{kind}.{value}`. A configured value the
 * package has no string for falls back to a headline of the key ("lost_item" →
 * "Lost Item") — publish the lang files (`dynamic-ui-lang`) to word it properly.
 */
final class TicketOptions
{
    public const KIND_STATUS   = 'statuses';
    public const KIND_PRIORITY = 'priorities';
    public const KIND_CATEGORY = 'categories';

    /** @return string[] */
    public static function statuses(): array
    {
        return Ticket::STATUSES;
    }

    /** @return string[] */
    public static function priorities(): array
    {
        return array_values((array) config('dynamic-ui.tickets.priorities', ['low', 'normal', 'high', 'urgent']));
    }

    /** @return string[] */
    public static function categories(): array
    {
        return array_values((array) config('dynamic-ui.tickets.categories', ['general', 'other']));
    }

    public static function defaultPriority(): string
    {
        $default = config('dynamic-ui.tickets.default_priority', 'normal');

        return in_array($default, self::priorities(), true) ? $default : (self::priorities()[0] ?? 'normal');
    }

    public static function defaultCategory(): string
    {
        $default = config('dynamic-ui.tickets.default_category', 'general');

        return in_array($default, self::categories(), true) ? $default : (self::categories()[0] ?? 'general');
    }

    public static function label(string $kind, ?string $value): ?string
    {
        if ($value === null || $value === '')
        {
            return null;
        }

        $key = "dynamic-ui::tickets.{$kind}.{$value}";
        $label = trans($key);

        return is_string($label) && $label !== $key ? $label : Str::headline($value);
    }

    public static function statusLabel(?string $value): ?string
    {
        return self::label(self::KIND_STATUS, $value);
    }

    public static function priorityLabel(?string $value): ?string
    {
        return self::label(self::KIND_PRIORITY, $value);
    }

    public static function categoryLabel(?string $value): ?string
    {
        return self::label(self::KIND_CATEGORY, $value);
    }

    public static function color(string $kind, ?string $value): BadgeColor
    {
        return match ($kind) {
            self::KIND_STATUS => match ($value) {
                Ticket::STATUS_OPEN        => BadgeColor::Blue,
                Ticket::STATUS_IN_PROGRESS => BadgeColor::Amber,
                Ticket::STATUS_RESOLVED    => BadgeColor::Green,
                default                    => BadgeColor::Gray,
            },
            self::KIND_PRIORITY => match ($value) {
                'urgent' => BadgeColor::Red,
                'high'   => BadgeColor::Orange,
                'normal' => BadgeColor::Blue,
                default  => BadgeColor::Gray,
            },
            default => BadgeColor::Gray,
        };
    }

    /**
     * Badge colours keyed by the LOCALIZED LABEL — the cell renders the label, so
     * that is what `badgeColors()` has to match on.
     *
     * @return array<string, BadgeColor>
     */
    public static function labelColors(string $kind): array
    {
        $map = [];
        foreach (self::values($kind) as $value)
        {
            $map[self::label($kind, $value)] = self::color($kind, $value);
        }

        return $map;
    }

    public static function statusLabelColors(): array
    {
        return self::labelColors(self::KIND_STATUS);
    }

    public static function priorityLabelColors(): array
    {
        return self::labelColors(self::KIND_PRIORITY);
    }

    /** @return SelectInputValue[] dropdown options for a table/form select */
    public static function selectOptions(string $kind, ?string $selected = null): array
    {
        return array_map(
            fn (string $value) => new SelectInputValue(value: $value, text: self::label($kind, $value), selectedValue: $selected),
            self::values($kind),
        );
    }

    /** @return string[] */
    public static function values(string $kind): array
    {
        return match ($kind) {
            self::KIND_STATUS   => self::statuses(),
            self::KIND_PRIORITY => self::priorities(),
            self::KIND_CATEGORY => self::categories(),
            default             => throw new \InvalidArgumentException("Unknown ticket option kind '{$kind}'."),
        };
    }

    /**
     * The `meta` shape: `[{value, label, color: {background_color, text_color}}]`.
     * Colours travel with the options so the frontend never keeps its own
     * status → colour table that can drift from this one.
     */
    public static function describe(string $kind): array
    {
        return array_map(fn (string $value) => [
            'value' => $value,
            'label' => self::label($kind, $value),
            'color' => self::color($kind, $value)->toArray(),
        ], self::values($kind));
    }
}
