<?php

namespace AriyaTech\DynamicUI\Contracts;

use Illuminate\Http\UploadedFile;

/**
 * Speech → text on the SERVER, for the languages a browser cannot dictate.
 *
 * The frontend dictates through the browser's own Web Speech API where it can
 * (English and Arabic in Chromium) and records + uploads where it cannot —
 * Central Kurdish (Sorani) is the case this exists for. Bound from
 * `dynamic-ui.voice.driver`; bind your own to use another service.
 */
interface SpeechTranscriber
{
    /**
     * @param string $language the app's short code ("ku")
     * @param string $locale   its BCP-47 tag from `dynamic-ui.voice.languages` ("ckb-IQ")
     *
     * @throws \AriyaTech\DynamicUI\Support\Voice\TranscriptionFailed
     */
    public function transcribe(UploadedFile $audio, string $language, string $locale): string;
}
