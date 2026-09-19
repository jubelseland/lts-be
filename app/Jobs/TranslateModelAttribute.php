<?php

namespace App\Jobs;

use App\Services\TranslationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;

final class TranslateModelAttribute implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60, 300];

    public int $timeout = 45;

    public function __construct(
        public readonly string $modelType,
        public readonly string $modelId,
        public readonly string $attribute,
        public readonly string $indonesian,
    ) {}

    public function handle(TranslationService $translationService): void
    {
        if (! is_a($this->modelType, Model::class, true)) {
            return;
        }

        $model = $this->modelType::query()->find($this->modelId);

        if (! $model instanceof Model || ! method_exists($model, 'translationPayload')) {
            return;
        }

        $payload = $model->translationPayload($this->attribute);

        if (($payload['id'] ?? null) !== $this->indonesian) {
            return;
        }

        $translation = $translationService->translateToEnglishOrNull(
            $this->indonesian,
            $this->attribute === 'content' ? 'html' : 'text',
        );

        if ($translation === null) {
            throw new RuntimeException('Google Translate did not return a translation.');
        }

        $model->setAttribute(
            $this->attribute,
            [
                'id' => $this->indonesian,
                'en' => $translation,
            ],
        );
        $model->saveQuietly();
    }
}
