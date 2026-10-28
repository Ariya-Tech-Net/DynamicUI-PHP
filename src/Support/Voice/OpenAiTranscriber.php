<?php

namespace AriyaTech\DynamicUI\Support\Voice;

use AriyaTech\DynamicUI\Contracts\SpeechTranscriber;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * OpenAI's `/audio/transcriptions` — or any service that speaks the same API
 * (set `base_url`): self-hosted Whisper servers and several hosted providers do.
 *
 * Language support differs per model and is not something this package can
 * promise; `languages` maps the app's codes to the ISO-639-1 hint the API takes,
 * and a code left out of it is sent WITHOUT a hint, letting the model detect it
 * rather than failing on a hint it does not accept. Test your target language
 * with a real recording before relying on it.
 */
class OpenAiTranscriber implements SpeechTranscriber
{
    public function transcribe(UploadedFile $audio, string $language, string $locale): string
    {
        $config = (array) config('dynamic-ui.voice.openai', []);
        $key = $config['key'] ?? null;

        if (! is_string($key) || $key === '')
        {
            throw new TranscriptionFailed('dynamic-ui.voice.openai.key is not set.');
        }

        $hint = ((array) ($config['languages'] ?? []))[$language] ?? null;

        try
        {
            $response = Http::withToken($key)
                ->timeout((int) ($config['timeout'] ?? 30))
                ->attach('file', $audio->getContent(), $this->filename($audio))
                ->post(rtrim((string) ($config['base_url'] ?? 'https://api.openai.com/v1'), '/') . '/audio/transcriptions', array_filter([
                    'model'           => $config['model'] ?? 'gpt-4o-transcribe',
                    'language'        => $hint,
                    'response_format' => 'json',
                ], fn ($value) => $value !== null));
        }
        catch (Throwable $e)
        {
            throw new TranscriptionFailed('Transcription request failed: ' . $e->getMessage(), previous: $e);
        }

        if (! $response->successful())
        {
            throw new TranscriptionFailed("Transcription failed ({$response->status()}): " . $response->body());
        }

        return trim((string) $response->json('text', ''));
    }

    /** The API picks the decoder from the extension, so the name must carry one. */
    private function filename(UploadedFile $audio): string
    {
        $extension = $audio->guessExtension() ?: $audio->getClientOriginalExtension() ?: 'webm';

        return 'speech.' . $extension;
    }
}
