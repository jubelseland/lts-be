<?php

namespace App\Filament\App\Resources\FinanceBills\Pages;

use App\Actions\Finance\CreateFinanceBill;
use App\Filament\App\Resources\FinanceBills\FinanceBillResource;
use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

class ManageFinanceBills extends ManageTenantRecords
{
    protected static string $resource = FinanceBillResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('createBill')
                ->label('Buat Tagihan')
                ->schema(FinanceBillResource::createFormComponents())
                ->visible(fn (): bool => FinanceBillResource::canCreate())
                ->action(function (array $data): void {
                    $user = auth()->user();
                    abort_unless($user instanceof User, 403);

                    $recipientType = $data['recipient_type'] ?? CreateFinanceBill::TARGET_INDIVIDUAL;

                    if ($recipientType === CreateFinanceBill::TARGET_INDIVIDUAL) {
                        app(CreateFinanceBill::class)($user, $data);
                        Notification::make()->success()->title('Tagihan diterbitkan')->send();

                        return;
                    }

                    $bills = app(CreateFinanceBill::class)->createMany($user, $data);
                    Notification::make()->success()->title($bills->count() . ' tagihan diterbitkan')->send();
                }),
        ];
    }
}
