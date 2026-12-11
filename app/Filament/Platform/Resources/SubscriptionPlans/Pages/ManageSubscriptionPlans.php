<?php

namespace App\Filament\Platform\Resources\SubscriptionPlans\Pages;

use App\Filament\Platform\Resources\SubscriptionPlans\SubscriptionPlanResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSubscriptionPlans extends ManageRecords
{
    protected static string $resource = SubscriptionPlanResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tambah Paket')
                ->createAnother(false),
        ];
    }
}
