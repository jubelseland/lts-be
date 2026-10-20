<?php

namespace App\Filament\App\Resources\MarketplaceProducts\Pages;

use App\Filament\App\Resources\MarketplaceProducts\MarketplaceProductResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;

class CreateMarketplaceProduct extends CreateRecord
{
    protected static string $resource = MarketplaceProductResource::class;

    protected static ?string $title = 'Tambah Produk';

    /** @param array<string, mixed> $data */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $user = auth()->user();

        abort_unless($user instanceof User && is_string($user->tenant_id) && $user->tenant_id !== '', 403);

        return [
            ...$data,
            'image_path' => MarketplaceProductResource::primaryImagePath($data['image_paths'] ?? null),
            'tenant_id' => $user->tenant_id,
        ];
    }
}
