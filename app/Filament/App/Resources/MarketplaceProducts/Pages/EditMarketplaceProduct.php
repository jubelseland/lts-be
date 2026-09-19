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
            'image_path' => $record->getRawOriginal('image_path'),
        ];
    }
}
