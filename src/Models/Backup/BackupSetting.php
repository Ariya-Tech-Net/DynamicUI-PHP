<?php

namespace AriyaTech\DynamicUI\Models\Backup;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The admin-controlled half of the Telegram backup settings.
 *
 * ONE row. `current()` is the only way in, and it never returns null — an install
 * that has not opened the screen gets an empty model whose accessors all fall
 * through to `config('dynamic-ui.backup.*')`. That is what lets this ship without
 * changing the behaviour of a single existing install.
 *
 * Every column is nullable and every read is "row ?? config", in that order, so:
 *
 *   - untouched install        → behaves exactly as before
 *   - admin sets a token       → that token wins over env
 *   - admin clears the field   → back to env, not to a broken empty token
 */
class BackupSetting extends Model
{
    protected $table = 'dynamic_ui_backup_settings';

    protected $fillable = [
        'telegram_token',
        'telegram_chat_id',
        'times',
        'zip_password',
        'keep_last',
        'is_enabled',
    ];

    protected $casts = [
        'times'      => 'array',
        'keep_last'  => 'integer',
        'is_enabled' => 'boolean',
    ];

    /**
     * The settings row, or an empty (unsaved) model.
     *
     * Wrapped because this is reached from the SERVICE PROVIDER, which runs during
     * `artisan migrate` on a database where the table does not exist yet, and
     * during `config:cache` on a box with no database at all. A settings lookup
     * must never be the reason an install cannot boot, so any failure degrades to
     * "no row" and the config fallback takes over.
     */
    public static function current(): self
    {
        try
        {
            if (! Schema::hasTable((new self())->getTable()))
            {
                return new self();
            }

            return self::query()->orderBy('id')->first() ?? new self();
        }
        catch (Throwable)
        {
            return new self();
        }
    }

    /** The bot token: the admin's, else the configured/baked-in one. */
    public function token(): ?string
    {
        return $this->trimmed('telegram_token')
            ?? $this->configString('telegram.token');
    }

    public function chatId(): ?string
    {
        return $this->trimmed('telegram_chat_id')
            ?? $this->configString('telegram.chat_id');
    }

    /**
     * The times of day to send at, as "H:i", sorted and de-duplicated.
     *
     * Falls back to config, and finally to the single configured cron's own time
     * — so an install that never opens the screen keeps its existing slot instead
     * of being silently moved.
     *
     * @return array<int, string>
     */
    /*
     * NOT named times(). Eloquent's getAttribute() falls through to a method of
     * the same name when the attribute is absent and tries to treat it as a
     * relation -- and on `new BackupSetting()`, which current() returns for any
     * install that has never opened the screen, `times` IS absent. It would have
     * thrown "must return a relationship instance" on exactly the default path.
     */
    public function sendTimes(): array
    {
        $raw = $this->getAttribute('times') ?? config('dynamic-ui.backup.times');

        $times = [];

        foreach ((array) $raw as $value)
        {
            $normalised = self::normaliseTime($value);

            if ($normalised !== null)
            {
                $times[$normalised] = true;
            }
        }

        if ($times === [])
        {
            return [$this->timeFromConfiguredCron()];
        }

        $times = array_keys($times);
        sort($times);

        return $times;
    }

    /**
     * Accepts "2:30", "02:30", "7:00 pm", "8pm" and returns "H:i", or null.
     *
     * Deliberately forgiving: this parses what a human typed into a settings
     * screen, and rejecting "8pm" because it lacks a colon would be a worse
     * answer than understanding it.
     */
    public static function normaliseTime(mixed $value): ?string
    {
        if (! is_string($value) && ! is_int($value))
        {
            return null;
        }

        $value = strtolower(trim((string) $value));

        if ($value === '')
        {
            return null;
        }

        if (! preg_match('/^(\d{1,2})(?::(\d{2}))?\s*(am|pm)?$/', $value, $m))
        {
            return null;
        }

        $hour = (int) $m[1];
        $minute = isset($m[2]) ? (int) $m[2] : 0;
        $meridiem = $m[3] ?? null;

        if ($meridiem === 'pm' && $hour < 12)
        {
            $hour += 12;
        }
        elseif ($meridiem === 'am' && $hour === 12)
        {
            $hour = 0;
        }

        if ($hour > 23 || $minute > 59)
        {
            return null;
        }

        return sprintf('%02d:%02d', $hour, $minute);
    }

    /** The password the .sql.zip is encrypted with, or null for none. */
    public function zipPassword(): ?string
    {
        return $this->trimmed('zip_password')
            ?? $this->configString('zip_password');
    }

    /**
     * How many messages to leave in the chat. 0 = keep everything.
     *
     * Defaults to 0 rather than a number, because pruning DELETES from a chat the
     * package does not own. That has to be asked for.
     */
    public function keepLast(): int
    {
        $value = $this->keep_last ?? (int) config('dynamic-ui.backup.keep_last', 0);

        return max(0, $value);
    }

    public function enabled(): bool
    {
        return $this->is_enabled ?? (bool) config('dynamic-ui.backup.enabled', true);
    }

    /**
     * Cron expressions covering every chosen time — usually one, sometimes more.
     *
     * One expression cannot express 02:30 and 19:00 together: a cron has a single
     * minute field, so mixed minutes need separate entries. The times are grouped
     * BY MINUTE, which collapses the common case (everything on the hour) into a
     * single `0 19,20 * * *` while still handling `30 2 * * *` alongside it.
     *
     * The provider registers one scheduled command per expression.
     *
     * @return array<int, string>
     */
    public function cronExpressions(): array
    {
        $byMinute = [];

        foreach ($this->sendTimes() as $time)
        {
            [$hour, $minute] = array_map('intval', explode(':', $time));
            $byMinute[$minute][] = $hour;
        }

        ksort($byMinute);

        $expressions = [];

        foreach ($byMinute as $minute => $hours)
        {
            sort($hours);
            $expressions[] = $minute . ' ' . implode(',', array_unique($hours)) . ' * * *';
        }

        return $expressions;
    }

    /**
     * The time inside the configured cron, so an install with no `times` keeps
     * the slot it already had rather than jumping to a package default.
     */
    private function timeFromConfiguredCron(): string
    {
        $cron = (string) config('dynamic-ui.backup.schedule', '17 3 * * *');
        $parts = preg_split('/\s+/', trim($cron)) ?: [];

        $minute = isset($parts[0]) && is_numeric($parts[0]) ? (int) $parts[0] : 17;
        $hour = isset($parts[1]) && is_numeric($parts[1]) ? (int) $parts[1] : 3;

        return sprintf('%02d:%02d', min(23, $hour), min(59, $minute));
    }

    private function trimmed(string $column): ?string
    {
        $value = $this->getAttribute($column);

        if (! is_string($value))
        {
            return null;
        }

        $value = trim($value);

        // Blank is "unset", not a token of "" — otherwise clearing the field in the
        // admin screen would break backups instead of restoring the env default.
        return $value === '' ? null : $value;
    }

    private function configString(string $key): ?string
    {
        $value = config('dynamic-ui.backup.' . $key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
