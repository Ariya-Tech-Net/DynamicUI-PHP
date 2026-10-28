<?php

namespace AriyaTech\DynamicUI\Support\Voice;

use AriyaTech\DynamicUI\Contracts\SpeechTranscriber;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Google Cloud Speech-to-Text V2, synchronous `recognize`.
 *
 * This is the driver for Central Kurdish: Google's V2 language table lists
 * `ckb-IQ` on the `chirp` / `chirp_2` models in a few regions (asia-southeast1
 * at the time of writing) — check the current table before changing `location`
 * or `model`, since availability is per region AND per model.
 *
 * Auth is a service-account key (path or raw JSON in `credentials`). The access
 * token is minted here from a signed JWT rather than through google/auth, so the
 * package gains no dependency for one HTTP call; it is cached for just under its
 * hour of validity.
 *
 * Synchronous recognition caps audio at about a minute — plenty for dictating a
 * ticket, and the frontend stops recording well before it.
 */
class GoogleSpeechTranscriber implements SpeechTranscriber
{
    private const SCOPE = 'https://www.googleapis.com/auth/cloud-platform';

    public function transcribe(UploadedFile $audio, string $language, string $locale): string
    {
        $config = (array) config('dynamic-ui.voice.google', []);
        $credentials = $this->credentials($config['credentials'] ?? null);
        $project = $config['project'] ?: ($credentials['project_id'] ?? null);
        $location = $config['location'] ?? 'asia-southeast1';

        if (! $project)
        {
            throw new TranscriptionFailed('dynamic-ui.voice.google.project is not set and the credentials name none.');
        }

        $host = $location === 'global' ? 'speech.googleapis.com' : "{$location}-speech.googleapis.com";
        $url = "https://{$host}/v2/projects/{$project}/locations/{$location}/recognizers/_:recognize";

        try
        {
            $response = Http::withToken($this->accessToken($credentials))
                ->timeout((int) ($config['timeout'] ?? 30))
                ->post($url, [
                    'config'  => [
                        // The browser records WebM/Opus (MP4 on Safari); V2 detects both.
                        'autoDecodingConfig' => (object) [],
                        'languageCodes'      => [$locale],
                        'model'              => $config['model'] ?? 'chirp_2',
                        'features'           => ['enableAutomaticPunctuation' => true],
                    ],
                    'content' => base64_encode($audio->getContent()),
                ]);
        }
        catch (Throwable $e)
        {
            throw new TranscriptionFailed('Transcription request failed: ' . $e->getMessage(), previous: $e);
        }

        if (! $response->successful())
        {
            throw new TranscriptionFailed("Transcription failed ({$response->status()}): " . $response->body());
        }

        // One result per stretch of speech; each carries ranked alternatives.
        return trim(collect((array) $response->json('results', []))
            ->map(fn ($result) => $result['alternatives'][0]['transcript'] ?? '')
            ->filter()
            ->implode(' '));
    }

    private function credentials(mixed $value): array
    {
        if (is_string($value) && $value !== '' && is_file($value))
        {
            $value = file_get_contents($value);
        }

        $decoded = is_string($value) ? json_decode($value, true) : $value;

        if (! is_array($decoded) || empty($decoded['client_email']) || empty($decoded['private_key']))
        {
            throw new TranscriptionFailed('dynamic-ui.voice.google.credentials must be a service-account key (file path or JSON).');
        }

        return $decoded;
    }

    private function accessToken(array $credentials): string
    {
        return Cache::remember('dynamic-ui:voice:google-token:' . md5($credentials['client_email']), 3300, function () use ($credentials) {
            $now = time();
            $segments = [
                $this->base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])),
                $this->base64Url(json_encode([
                    'iss'   => $credentials['client_email'],
                    'scope' => self::SCOPE,
                    'aud'   => 'https://oauth2.googleapis.com/token',
                    'iat'   => $now,
                    'exp'   => $now + 3600,
                ])),
            ];

            if (! openssl_sign(implode('.', $segments), $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256))
            {
                throw new TranscriptionFailed('Could not sign the Google token request with the configured private key.');
            }

            $segments[] = $this->base64Url($signature);

            $response = Http::asForm()->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion'  => implode('.', $segments),
            ]);

            $token = $response->json('access_token');

            if (! $response->successful() || ! is_string($token))
            {
                throw new TranscriptionFailed("Google token request failed ({$response->status()}): " . $response->body());
            }

            return $token;
        });
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
