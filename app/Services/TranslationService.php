<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

final class TranslationService
{
    public function translateToEnglish(string $indonesian, string $format = 'text'): string
    {
        return $this->translateToEnglishOrNull($indonesian, $format) ?? $indonesian;
    }

    public function translateToEnglishOrNull(string $indonesian, string $format = 'text'): ?string
    {
        if (blank($indonesian)) {
            return $indonesian;
        }

        $format = $format === 'html' ? 'html' : 'text';
        $apiKey = config('services.google_translate.key');

        if (blank($apiKey)) {
            return null;
        }

        $cacheKey = 'google-translate:v1:' . hash('sha256', $format . "\0" . $indonesian);
        $cachedTranslation = Cache::get($cacheKey);

        if (is_string($cachedTranslation) && filled($cachedTranslation)) {
            return $cachedTranslation;
        }

        try {
            $response = Http::timeout(10)
                ->retry(3, 250)
                ->acceptJson()
                ->withQueryParameters(['key' => $apiKey])
                ->post('https://translation.googleapis.com/language/translate/v2', [
                    'q' => $indonesian,
                    'source' => 'id',
                    'target' => 'en',
                    'format' => $format,
                ]);

            $translation = $response->json('data.translations.0.translatedText');

            if (! $response->successful()) {
                Log::warning('Google Translate request returned an unsuccessful response.', [
                    'status' => $response->status(),
                    'source_hash' => hash('sha256', $indonesian),
                    'format' => $format,
                ]);

                return null;
            }

            if (! is_string($translation) || blank($translation)) {
                Log::warning('Google Translate returned an empty translation.', [
                    'source_hash' => hash('sha256', $indonesian),
                    'format' => $format,
                ]);

                return null;
            }

            $translation = html_entity_decode($translation, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            Cache::put($cacheKey, $translation, now()->addSeconds(max(60, (int) config('services.google_translate.cache_ttl', 86400))));

            return $translation;
        } catch (Throwable $exception) {
            Log::warning('Google Translate request failed.', [
                'exception' => $exception::class,
                'source_hash' => hash('sha256', $indonesian),
                'format' => $format,
            ]);

            return null;
        }
    }
}
