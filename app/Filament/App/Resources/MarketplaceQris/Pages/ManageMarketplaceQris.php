<?php

namespace App\Filament\App\Resources\MarketplaceQris\Pages;

use App\Filament\App\Resources\MarketplaceQris\MarketplaceQrisResource;
use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Support\Enums\Width;

class ManageMarketplaceQris extends ManageTenantRecords
{
    protected static string $resource = MarketplaceQrisResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Buat QRIS')
                ->modalHeading('Tambah QRIS Marketplace')
                ->modalWidth(Width::TwoExtraLarge)
                ->modalSubmitActionLabel('Simpan QRIS')
                ->createAnother(false)
                ->mutateDataUsing(function (array $data): array {
                    $user = auth()->user();

                    return $user instanceof User
                        ? [...$data, 'tenant_id' => $user->tenant_id]
                        : $data;
                })
                ->visible(fn (): bool => MarketplaceQrisResource::canCreate()),
        ];
    }
}
