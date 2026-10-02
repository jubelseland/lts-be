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
        $value = $this->attributes[$attribute] ?? null;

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

    public function isTranslatedAttribute(string $key): bool
    {
        return in_array($key, [
            'name',
            'title',
            'description',
            'content',
            'message',
            'notes',
            'product_name_snapshot',
        ], true);
    }

    public function getAttributeValue($key)
    {
        $value = parent::getAttributeValue($key);

        if ($this->isTranslatedAttribute($key)) {
            return $this->translated($key);
        }

        return $value;
    }

    /** @param string|array{id?: string|null, en?: string|null}|null $value */
    protected function setTranslatedAttribute(string $attribute, string | array | null $value): void
    {
        unset($this->pendingTranslationAttributes[$attribute]);

        if ($value === null) {
            $this->attributes[$attribute] = null;

            return;
        }

        if (is_string($value) && str_starts_with(trim($value), '{')) {
            $decoded = json_decode($value, true);
            if (is_array($decoded) && (isset($decoded['id']) || isset($decoded['en']))) {
                $value = $decoded;
            }
        }

        if (is_array($value)) {
            $indonesian = $value['id'] ?? null;
            $english = $value['en'] ?? null;
        } else {
            $indonesian = $value;
            $english = null;
        }

        if ($indonesian === null && $english === null) {
            $this->attributes[$attribute] = null;

            return;
        }

        $this->attributes[$attribute] = json_encode([
            'id' => $indonesian,
            'en' => $english ?? $indonesian,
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
