<?php

namespace AriyaTech\DynamicUI\Http\Controllers;

use AriyaTech\DynamicUI\Contracts\SpeechTranscriber;
use AriyaTech\DynamicUI\Support\Voice\TranscriptionFailed;
use AriyaTech\DynamicUI\Support\Voice\VoiceConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * POST …/transcribe — `audio` (a recording) + `language` (an app code) → `{text}`.
 *
 * Mounted under every ticket portal (behind that portal's guard) and, when
 * `dynamic-ui.voice.route` is set, once more for voice input on any dynamic form.
 * Always authenticated and throttled: each call is billed by the speech provider,
 * and an open endpoint is a free transcription service for anyone who finds it.
 *
 * The audio is passed through and never stored.
 */
class VoiceTranscriptionController
{
    public function __invoke(Request $request, SpeechTranscriber $transcriber): JsonResponse
    {
        if (! VoiceConfig::enabled() || ! VoiceConfig::hasServerDriver())
        {
            abort(404);
        }

        $languages = VoiceConfig::languages();

        $data = $request->validate([
            // Browsers label a recording audio/webm, but finfo often reads the same
            // bytes as video/webm (and Safari's as video/mp4) — both are accepted.
            'audio'    => ['required', 'file', 'max:' . (int) config('dynamic-ui.voice.max_kb', 10240), 'mimetypes:audio/*,video/webm,video/mp4,video/ogg,application/ogg'],
            'language' => ['required', 'string', Rule::in(array_keys($languages))],
        ]);

        try
        {
            $text = $transcriber->transcribe($data['audio'], $data['language'], $languages[$data['language']]);
        }
        catch (TranscriptionFailed $e)
        {
            // The provider's message can carry request ids and quota details —
            // logged for the host, replaced with a plain sentence for the user.
            Log::warning('[dynamic-ui] voice transcription failed', ['error' => $e->getMessage()]);

            return response()->json(['message' => trans('dynamic-ui::voice.failed')], 502);
        }

        return response()->json(['text' => $text, 'language' => $data['language']]);
    }
}
