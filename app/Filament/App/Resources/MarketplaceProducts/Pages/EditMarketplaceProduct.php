<?php

namespace App\Filament\App\Resources\MarketplaceProducts\Pages;

use App\Filament\App\Resources\MarketplaceProducts\MarketplaceProductResource;
use App\Models\MarketplaceProduct;
use Filament\Resources\Pages\EditRecord;

class EditMarketplaceProduct extends EditRecord
{
    protected static string $resource = MarketplaceProductResource::class;

    protected static ?string $title = 'Edit Produk';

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
            'price' => filled($record->price) ? (string) (int) round((float) $record->price) : null,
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
