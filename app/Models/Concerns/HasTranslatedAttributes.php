<?php

namespace App\Models\Concerns;

use App\Jobs\TranslateModelAttribute;
use App\Services\TranslationService;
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
        if (is_array($value)) {
            unset($this->pendingTranslationAttributes[$attribute]);
            $indonesian = $value['id'] ?? null;
            $english = $value['en'] ?? null;
        } else {
            $indonesian = $value;
            unset($this->pendingTranslationAttributes[$attribute]);

            if (blank($value)) {
                $english = null;
            } elseif ($this->shouldQueueTranslations()) {
                $english = (string) $value;
                $this->pendingTranslationAttributes[$attribute] = (string) $value;
            } else {
                $english = app(TranslationService::class)->translateToEnglish(
                    (string) $value,
                    $this->translationFormat($attribute),
                );
            }
        }

        $this->attributes[$attribute] = json_encode([
            'id' => $indonesian,
            'en' => $english,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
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
