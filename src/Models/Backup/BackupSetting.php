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
        'per_day',
        'keep_last',
        'is_enabled',
    ];

    protected $casts = [
        'per_day'    => 'integer',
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

    /** Dumps per day, clamped to something a scheduler can express. */
    public function perDay(): int
    {
        $value = $this->per_day ?? (int) config('dynamic-ui.backup.per_day', 1);

        return max(1, min(24, $value));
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
     * The cron expression for `perDay()` runs, spread evenly across the day.
     *
     * Derived rather than stored: the admin picks "4 times a day" and the package
     * works out `7 0,6,12,18 * * *`. Minute 7 rather than 0 so a fleet of installs
     * does not all dump on the hour.
     *
     * A per_day that does not divide 24 (5, 7, 9…) falls back to an interval that
     * does, because an uneven cron would silently run a different number of times
     * than the number the admin chose — the one thing this setting promises.
     */
    public function cron(): string
    {
        $perDay = $this->perDay();

        if ($perDay <= 1)
        {
            return (string) config('dynamic-ui.backup.schedule', '17 3 * * *');
        }

        $every = (int) max(1, floor(24 / $perDay));

        // Snap to a divisor of 24 so every day gets the same number of runs.
        foreach ([12, 8, 6, 4, 3, 2, 1] as $candidate)
        {
            if ($every >= $candidate)
            {
                $every = $candidate;
                break;
            }
        }

        $hours = implode(',', range(0, 23, $every));

        return "7 {$hours} * * *";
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
