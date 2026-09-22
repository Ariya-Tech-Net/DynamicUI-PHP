<?php

namespace AriyaTech\DynamicUI\Support;

use AriyaTech\DynamicUI\Models\Backup\BackupSetting;

/**
 * Validate and store what the backup settings screen submitted.
 *
 * Lives in the package rather than in each host so the two rules that are easy
 * to get wrong are written once:
 *
 *   1. a BLANK token keeps the stored one (it is a secret the form never echoes
 *      back, so "unchanged" and "cleared" look identical on the wire);
 *   2. the same applies to the zip password -- the dump is useless to whoever
 *      holds only the old one, so clearing it has to be deliberate;
 *   3. times are normalised, so "8pm", "7:00 pm" and "19:00" all land as "H:i"
 *      and the schedule builder never has to parse free text.
 */
class BackupSettingsWriter
{
    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'is_enabled'       => ['nullable', 'boolean'],
            'telegram_token'   => ['nullable', 'string', 'max:255'],
            'telegram_chat_id' => ['nullable', 'string', 'max:64'],
            'zip_password'     => ['nullable', 'string', 'max:255'],
            'keep_last'        => ['nullable', 'integer', 'min:0', 'max:1000'],

            // Free text, validated by parsing rather than by pattern: the times
            // arrive as whatever the admin typed, and BackupSetting::normaliseTime()
            // is the single definition of what is acceptable.
            'times'   => ['nullable', 'array', 'max:24'],
            'times.*' => ['nullable', 'string', 'max:10'],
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

        // Same "blank keeps it" rule as the token, for the same reason: the form
        // never echoes the password back, so an admin editing the chat id would
        // otherwise silently strip the encryption off every future dump. "-"
        // clears it explicitly.
        $password = isset($data['zip_password']) ? trim((string) $data['zip_password']) : '';

        if ($password === '-')
        {
            $settings->zip_password = null;
        }
        elseif ($password !== '')
        {
            $settings->zip_password = $password;
        }

        if (array_key_exists('times', $data))
        {
            $times = [];

            foreach ((array) ($data['times'] ?? []) as $value)
            {
                $normalised = BackupSetting::normaliseTime($value);

                // Unparseable entries are DROPPED rather than rejected: a blank
                // row in a repeatable list is how a form says "no more", and
                // failing the whole save over one would be hostile.
                if ($normalised !== null)
                {
                    $times[$normalised] = true;
                }
            }

            $times = array_keys($times);
            sort($times);

            // [] means "no explicit times" and falls back to config, not "never
            // run" -- disabling is what is_enabled is for.
            $settings->times = $times ?: null;
        }

        if (array_key_exists('keep_last', $data) && $data['keep_last'] !== null)
        {
            $settings->keep_last = max(0, (int) $data['keep_last']);
        }

        $settings->save();

        return $settings;
    }
}
