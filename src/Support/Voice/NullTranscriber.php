<?php

namespace AriyaTech\DynamicUI\Support\Voice;

use AriyaTech\DynamicUI\Contracts\SpeechTranscriber;
use Illuminate\Http\UploadedFile;

/**
 * No server driver configured. The endpoint is not advertised in that case
 * (VoiceConfig sends no `transcribeUrl`), so reaching this means a client called
 * it anyway — refused, rather than answered with an empty transcript that would
 * look like silence.
 */
class NullTranscriber implements SpeechTranscriber
{
    public function transcribe(UploadedFile $audio, string $language, string $locale): string
    {
        throw new TranscriptionFailed('No speech transcription driver is configured (dynamic-ui.voice.driver).');
    }
}
