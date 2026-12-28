<?php

namespace App\Filament\App\Resources\MarketplaceProducts\Pages;

use App\Filament\App\Resources\MarketplaceProducts\MarketplaceProductResource;
use App\Filament\App\Resources\MarketplaceProducts\Pages\Concerns\ReportsProductSaveRestrictions;
use App\Models\MarketplaceProduct;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Validation\ValidationException;
use LogicException;

class EditMarketplaceProduct extends EditRecord
{
    use ReportsProductSaveRestrictions;

    protected static string $resource = MarketplaceProductResource::class;

    protected static ?string $title = 'Edit Produk';

    public function save(bool $shouldRedirect = true, bool $shouldSendSavedNotification = true): void
    {
        try {
            parent::save($shouldRedirect, $shouldSendSavedNotification);
        } catch (LogicException | ValidationException $exception) {
            if (! $this->reportProductSaveRestriction($exception)) {
                throw $exception;
            }

            $this->getRecord()->refresh();
        }
    }

    protected function onValidationError(ValidationException $exception): void
    {
        parent::onValidationError($exception);

        $firstError = collect($exception->errors())->flatten()->first();

        Notification::make()
            ->danger()
            ->title('Periksa kembali data produk')
            ->body(is_string($firstError) ? $firstError : 'Ada data yang belum sesuai. Periksa kembali kolom yang ditandai.')
            ->send();
    }

    /** @param array<string, mixed> $data */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();

        if (! $record instanceof MarketplaceProduct) {
            return $data;
        }

        return [
            ...$data,
            'name_id' => $record->name_id,
            'description_id' => $record->description_id,
            'price' => MarketplaceProductResource::normalizeMoneyInputState($record->getRawOriginal('price') ?? $record->price),
            'image_paths' => $record->image_paths ?: array_filter([$record->getRawOriginal('image_path')]),
        ];
    }

    /** @param array<string, mixed> $data */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return [
            ...$data,
            'image_path' => MarketplaceProductResource::primaryImagePath($data['image_paths'] ?? null),
        ];
    }
}
