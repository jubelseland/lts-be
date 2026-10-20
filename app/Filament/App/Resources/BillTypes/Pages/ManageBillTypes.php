<?php

namespace App\Filament\App\Resources\BillTypes\Pages;

use App\Filament\App\Resources\BillTypes\BillTypeResource;
use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Models\BillType;
use App\Models\User;
use App\Services\RecurringFinanceBillIssuer;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;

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
                ->after(function (BillType $record): void {
                    $record->setAttribute('new_recurring_bill_count', app(RecurringFinanceBillIssuer::class)->issueForTenant((string) $record->tenant_id));
                })
                ->successNotification(fn (Notification $notification, BillType $record): Notification => BillTypeResource::recurringNotification($notification, $record))
                ->visible(fn (): bool => static::getResource()::canCreate()),
        ];
    }
}
