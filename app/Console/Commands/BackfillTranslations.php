<?php

namespace App\Console\Commands;

use App\Jobs\TranslateModelAttribute;
use App\Models\Announcement;
use App\Models\FinanceBill;
use App\Models\HomeBanner;
use App\Models\MarketplaceOrderItem;
use App\Models\MarketplaceProduct;
use App\Models\Notification;
use App\Models\TrainingScheduleTemplate;
use App\Models\TrainingSession;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

#[Signature('translations:backfill {--model=all : Model alias to backfill} {--id= : Only backfill one record}')]
#[Description('Queue missing English translations for bilingual content')]
final class BackfillTranslations extends Command
{
    /** @var array<string, array{class: class-string<Model>, attributes: list<string>}> */
    private const MODELS = [
        'announcement' => ['class' => Announcement::class, 'attributes' => ['title', 'content']],
        'notification' => ['class' => Notification::class, 'attributes' => ['title', 'message']],
        'marketplace-product' => ['class' => MarketplaceProduct::class, 'attributes' => ['name', 'description']],
        'marketplace-order-item' => ['class' => MarketplaceOrderItem::class, 'attributes' => ['product_name_snapshot']],
        'home-banner' => ['class' => HomeBanner::class, 'attributes' => ['description']],
        'training-schedule' => ['class' => TrainingScheduleTemplate::class, 'attributes' => ['training_focus', 'training_focus_description']],
        'training-session' => ['class' => TrainingSession::class, 'attributes' => ['training_focus', 'training_focus_description', 'notes']],
        'finance-bill' => ['class' => FinanceBill::class, 'attributes' => ['title', 'notes']],
    ];

    public function handle(): int
    {
        if (blank(config('services.google_translate.key'))) {
            $this->error('GOOGLE_TRANSLATE_API_KEY belum dikonfigurasi.');

            return self::FAILURE;
        }

        $modelOption = (string) $this->option('model');
        $models = $modelOption === 'all'
            ? self::MODELS
            : (isset(self::MODELS[$modelOption]) ? [$modelOption => self::MODELS[$modelOption]] : []);

        if ($models === []) {
            $this->error('Model tidak valid. Pilihan: ' . implode(', ', array_keys(self::MODELS)) . ', all.');

            return self::FAILURE;
        }

        $queued = 0;

        foreach ($models as $definition) {
            $modelClass = $definition['class'];
            $query = $modelClass::query();

            if (filled($this->option('id'))) {
                $query->whereKey((string) $this->option('id'));
            }

            /** @param Collection<int, Model> $records */
            $query->chunkById(100, function (Collection $records) use ($definition, &$queued): void {
                foreach ($records as $record) {
                    foreach ($definition['attributes'] as $attribute) {
                        $payload = $record->translationPayload($attribute);

                        if (blank($payload['id']) || ($payload['en'] !== null && $payload['en'] !== $payload['id'])) {
                            continue;
                        }

                        TranslateModelAttribute::dispatch(
                            $record::class,
                            (string) $record->getKey(),
                            $attribute,
                            $payload['id'],
                        )->afterCommit();
                        $queued++;
                    }
                }
            });
        }

        $this->info("{$queued} translation job(s) queued.");

        return self::SUCCESS;
    }
}
