<?php

namespace App\Models\Concerns;

use App\Jobs\TranslateModelAttribute;
use Illuminate\Database\Eloquent\Model;

trait HasTranslatedAttributes
{
    /** @var array<string, string> */
    protected array $pendingTranslationAttributes = [];

    protected static function bootHasTranslatedAttributes(): void
    {
        static::saved(function (Model $model): void {
            if (! $model->shouldQueueTranslations()) {
                $model->pendingTranslationAttributes = [];

                return;
            }

            foreach ($model->pendingTranslationAttributes as $attribute => $indonesian) {
                TranslateModelAttribute::dispatch(
                    $model::class,
                    (string) $model->getKey(),
                    $attribute,
                    $indonesian,
                )->afterCommit();
            }

            $model->pendingTranslationAttributes = [];
        });
    }

    /** @return array{id: ?string, en: ?string} */
    public function translationPayload(string $attribute): array
    {
        $value = $this->getAttribute($attribute);

        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : ['id' => $value, 'en' => $value];
        }

        return [
            'id' => is_array($value) && isset($value['id']) ? (string) $value['id'] : null,
            'en' => is_array($value) && isset($value['en']) ? (string) $value['en'] : null,
        ];
    }

    public function translated(string $attribute, string $locale = 'id'): ?string
    {
        return $this->translationPayload($attribute)[$locale] ?? null;
    }

    /** @param string|array{id?: string|null, en?: string|null}|null $value */
    protected function setTranslatedAttribute(string $attribute, string | array | null $value): void
    {
        unset($this->pendingTranslationAttributes[$attribute]);

        // Bilingual storage is disabled: the value is persisted verbatim so the
        // Filament forms and rich editors keep receiving plain strings. Arrays are
        // still accepted so existing callers stay compatible.
        if (is_array($value)) {
            $value = $value['id'] ?? $value['en'] ?? null;
        }

        $this->attributes[$attribute] = $value;
    }

    protected function shouldQueueTranslations(): bool
    {
        return filled(config('services.google_translate.key'))
            && (bool) config('services.google_translate.async', true)
            && config('queue.default') !== 'sync';
    }

    public function translationFormat(string $attribute): string
    {
        return static::translatedAttributeFormats()[$attribute] ?? 'text';
    }

    /** @return array<string, string> */
    protected static function translatedAttributeFormats(): array
    {
        return ['content' => 'html'];
    }
}
