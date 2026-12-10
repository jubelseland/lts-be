<?php

namespace App\Filament\App\Resources\BillTypes\Pages;

use App\Filament\App\Resources\BillTypes\BillTypeResource;
use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Models\User;
use Filament\Actions\CreateAction;

class ManageBillTypes extends ManageTenantRecords
{
    protected static string $resource = BillTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Buat Jenis Tagihan')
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
