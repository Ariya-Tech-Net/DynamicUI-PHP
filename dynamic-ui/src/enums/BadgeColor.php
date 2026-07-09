<?php

namespace AriyaTech\DynamicUI\enums;

/**
 * Curated, accessible badge color pairs — a light background with readable
 * dark text of the same hue (Tailwind's 100 / 800 shades), the combinations
 * that look good as table/status badges.
 *
 * Use with {@see \AriyaTech\DynamicUI\Models\Table\TableColumn::badge()}.
 */
enum BadgeColor: string {
    case Gray    = 'gray';
    case Red     = 'red';
    case Orange  = 'orange';
    case Amber   = 'amber';
    case Yellow  = 'yellow';
    case Lime    = 'lime';
    case Green   = 'green';
    case Emerald = 'emerald';
    case Teal    = 'teal';
    case Cyan    = 'cyan';
    case Blue    = 'blue';
    case Indigo  = 'indigo';
    case Violet  = 'violet';
    case Purple  = 'purple';
    case Pink    = 'pink';
    case Rose    = 'rose';

    /** Light background hex. */
    public function backgroundColor(): string
    {
        return match ($this) {
            self::Gray    => '#F3F4F6',
            self::Red     => '#FEE2E2',
            self::Orange  => '#FFEDD5',
            self::Amber   => '#FEF3C7',
            self::Yellow  => '#FEF9C3',
            self::Lime    => '#ECFCCB',
            self::Green   => '#DCFCE7',
            self::Emerald => '#D1FAE5',
            self::Teal    => '#CCFBF1',
            self::Cyan    => '#CFFAFE',
            self::Blue    => '#DBEAFE',
            self::Indigo  => '#E0E7FF',
            self::Violet  => '#EDE9FE',
            self::Purple  => '#F3E8FF',
            self::Pink    => '#FCE7F3',
            self::Rose    => '#FFE4E6',
        };
    }

    /** Readable dark text hex, paired with the background above. */
    public function textColor(): string
    {
        return match ($this) {
            self::Gray    => '#1F2937',
            self::Red     => '#991B1B',
            self::Orange  => '#9A3412',
            self::Amber   => '#92400E',
            self::Yellow  => '#854D0E',
            self::Lime    => '#3F6212',
            self::Green   => '#166534',
            self::Emerald => '#065F46',
            self::Teal    => '#115E59',
            self::Cyan    => '#155E75',
            self::Blue    => '#1E40AF',
            self::Indigo  => '#3730A3',
            self::Violet  => '#5B21B6',
            self::Purple  => '#6B21A8',
            self::Pink    => '#9D174B',
            self::Rose    => '#9F1239',
        };
    }

    /** @return array{background_color: string, text_color: string} */
    public function toArray(): array
    {
        return [
            'background_color' => $this->backgroundColor(),
            'text_color'       => $this->textColor(),
        ];
    }
}
