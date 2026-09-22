<?php

namespace AriyaTech\DynamicUI\Support;

use AriyaTech\DynamicUI\Models\Backup\BackupSetting;
use Illuminate\Validation\Rule;

/**
 * Validate and store what the backup settings screen submitted.
 *
 * Lives in the package rather than in each host so the two rules that are easy
 * to get wrong are written once:
 *
 *   1. a BLANK token keeps the stored one (it is a secret the form never echoes
 *      back, so "unchanged" and "cleared" look identical on the wire);
 *   2. `per_day` is constrained to divisors of 24, because the schedule is
 *      derived from it and an uneven interval would run a different number of
 *      times than the number the admin picked.
 */
class BackupSettingsWriter
{
    /** Only divisors of 24 — see BackupSetting::cron(). */
    public const PER_DAY = [1, 2, 3, 4, 6, 8, 12, 24];

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'is_enabled'       => ['nullable', 'boolean'],
            'telegram_token'   => ['nullable', 'string', 'max:255'],
            'telegram_chat_id' => ['nullable', 'string', 'max:64'],
            'per_day'          => ['nullable', 'integer', Rule::in(self::PER_DAY)],
            'keep_last'        => ['nullable', 'integer', 'min:0', 'max:1000'],
        ];
    }

    /**
     * Apply a validated payload to the single settings row, creating it if this
     * is the first save.
     */
    public static function save(array $data): BackupSetting
    {
        $settings = BackupSetting::query()->orderBy('id')->first() ?? new BackupSetting();

        $settings->is_enabled = array_key_exists('is_enabled', $data)
            ? (bool) $data['is_enabled']
            : $settings->is_enabled;

        // A blank token means "leave it alone", NOT "clear it". The form renders a
        // placeholder instead of the stored value, so an admin who edits the chat
        // id and saves would otherwise wipe the token without ever seeing it.
        //
        // Clearing is still possible, explicitly, with the literal "-".
        $token = isset($data['telegram_token']) ? trim((string) $data['telegram_token']) : '';

        if ($token === '-')
        {
            $settings->telegram_token = null;
        }
        elseif ($token !== '')
        {
            $settings->telegram_token = $token;
        }

        if (array_key_exists('telegram_chat_id', $data))
        {
            $chatId = trim((string) $data['telegram_chat_id']);
            $settings->telegram_chat_id = $chatId === '' ? null : $chatId;
        }

        if (array_key_exists('per_day', $data) && $data['per_day'] !== null)
        {
            $settings->per_day = (int) $data['per_day'];
        }

        if (array_key_exists('keep_last', $data) && $data['keep_last'] !== null)
        {
            $settings->keep_last = max(0, (int) $data['keep_last']);
        }

        $settings->save();

        return $settings;
    }
}
