<?php

namespace AriyaTech\DynamicUI\enums;

use DateTimeImmutable;
use DateTimeInterface;
use Throwable;

/**
 * A user's presence, rendered by the frontend as a coloured dot — green, yellow and
 * red ping; gray stays still — BESIDE another value: a table cell (on its avatar's
 * corner when it has one), a show field, a show-table column or the show header.
 * Attached with `->onlineStatus()` on each
 * ({@see \AriyaTech\DynamicUI\Models\Table\TableColumn::onlineStatus()}).
 *
 * The frontend also accepts a plain boolean (true ⇒ online, false/null ⇒ offline), so
 * an existing `is_online` flag needs no conversion. For a "last seen" timestamp use
 * {@see fromLastSeen()}.
 */
enum OnlineStatus: string {
    case Online  = 'online';   // green, pinging
    case Away    = 'away';     // yellow, pinging
    case Busy    = 'busy';     // red, pinging
    case Offline = 'offline';  // gray, still

    public function label(): string
    {
        return trans("dynamic-ui::status.{$this->value}");
    }

    /**
     * Every status => its translated label — what a column/field sends as
     * `status_labels`, so the dot's text follows the request's locale.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        $labels = [];
        foreach (self::cases() as $case)
        {
            $labels[$case->value] = $case->label();
        }

        return $labels;
    }

    /**
     * The same normalisation the frontend applies: a status, its value, a boolean
     * or 1/0, or an alias (`idle` ⇒ away, `dnd` ⇒ busy). Anything else ⇒ offline.
     */
    public static function fromValue(mixed $value): self
    {
        if ($value instanceof self)
        {
            return $value;
        }

        return match (strtolower(trim(var_export($value, true), "'"))) {
            'online', 'true', '1', 'active' => self::Online,
            'away', 'idle'                  => self::Away,
            'busy', 'dnd'                   => self::Busy,
            default                         => self::Offline,
        };
    }

    /**
     * Presence from a "last seen" time: within `$onlineMinutes` ⇒ online, within
     * `$awayMinutes` ⇒ away, older or never ⇒ offline.
     *
     *   OnlineStatus::fromLastSeen($student->last_seen_at)->value
     */
    public static function fromLastSeen(
        DateTimeInterface|string|null $lastSeen,
        int                           $onlineMinutes = 5,
        int                           $awayMinutes = 30,
    ): self
    {
        if (!$lastSeen)
        {
            return self::Offline;
        }

        try
        {
            $seen = $lastSeen instanceof DateTimeInterface ? $lastSeen : new DateTimeImmutable($lastSeen);
        }
        catch (Throwable)
        {
            return self::Offline;
        }

        $minutes = (time() - $seen->getTimestamp()) / 60;

        return match (true) {
            $minutes <= $onlineMinutes => self::Online,
            $minutes <= $awayMinutes   => self::Away,
            default                    => self::Offline,
        };
    }
}
