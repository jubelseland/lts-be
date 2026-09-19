<?php

namespace App\Filament\App\Resources\MarketplaceCategories\Pages;

use App\Filament\App\Resources\MarketplaceCategories\MarketplaceCategoryResource;
use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Models\User;
use Filament\Actions\CreateAction;

class ManageMarketplaceCategories extends ManageTenantRecords
{
    protected static string $resource = MarketplaceCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->modalWidth('3xl')
                ->mutateDataUsing(function (array $data): array {
                    $user = auth()->user();

                    return $user instanceof User
                        ? [...$data, 'tenant_id' => $user->tenant_id]
                        : $data;
                })
                ->visible(fn (): bool => static::getResource()::canCreate()),
        ];
    }
}
