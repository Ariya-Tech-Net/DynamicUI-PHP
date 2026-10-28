<?php

namespace AriyaTech\DynamicUI\Support\Voice;

/**
 * The voice-input settings the frontend needs, from `dynamic-ui.voice`.
 *
 *   languages        app code => BCP-47 tag the recogniser is asked for
 *   serverLanguages  codes the browser cannot dictate — recorded and sent to
 *                    `transcribeUrl` instead (Kurdish, by default)
 *   transcribeUrl    present only when a server driver is configured; without
 *                    it those languages show as unavailable rather than failing
 *                    after the user has finished speaking
 */
final class VoiceConfig
{
    public static function enabled(): bool
    {
        return (bool) config('dynamic-ui.voice.enabled', true);
    }

    public static function hasServerDriver(): bool
    {
        $driver = config('dynamic-ui.voice.driver');

        return is_string($driver) && $driver !== '' && $driver !== 'null';
    }

    /** @return array<string, string> */
    public static function languages(): array
    {
        return array_filter((array) config('dynamic-ui.voice.languages', []), 'is_string');
    }

    public static function forFrontend(?string $transcribeUrl): array
    {
        if (! self::enabled())
        {
            return ['enabled' => false];
        }

        return [
            'enabled'         => true,
            'languages'       => self::languages(),
            'serverLanguages' => array_values((array) config('dynamic-ui.voice.server_languages', [])),
            'transcribeUrl'   => self::hasServerDriver() ? $transcribeUrl : null,
            'maxSeconds'      => (int) config('dynamic-ui.voice.max_seconds', 55),
        ];
    }
}
