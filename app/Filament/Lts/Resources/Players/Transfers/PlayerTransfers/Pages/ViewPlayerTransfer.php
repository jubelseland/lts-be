<?php

namespace App\Filament\Lts\Resources\Players\Transfers\PlayerTransfers\Pages;

use App\Enums\PlayerTransferStatus;
use App\Filament\Lts\Resources\Players\Transfers\PlayerTransfers\PlayerTransferResource;
use App\Models\LtsUser;
use App\Models\PlayerTransfer;
use App\Services\PlayerTransferService;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Auth\Access\AuthorizationException;

class ViewPlayerTransfer extends ViewRecord
{
    protected static string $resource = PlayerTransferResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('approve')
                ->label('Setujui Transfer')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Setujui transfer pemain?')
                ->modalDescription(function (PlayerTransfer $record): string {
                    $effectiveDate = CarbonImmutable::parse((string) $record->effective_date);
                    $effectiveDate->locale('id');
                    $previousDate = $effectiveDate->subDay();
                    $previousDate->locale('id');

                    return 'Keanggotaan klub asal berakhir pada ' . $previousDate->translatedFormat('d F Y')
                        . '. Keanggotaan klub tujuan dimulai pada ' . $effectiveDate->translatedFormat('d F Y') . '.';
                })
                ->modalSubmitActionLabel('Setujui transfer')
                ->visible(fn (PlayerTransfer $record): bool => $record->status === PlayerTransferStatus::Pending && PlayerTransferResource::canCreate())
                ->action(fn (PlayerTransfer $record, PlayerTransferService $service) => $service->approve($record, $this->actor())),
            Action::make('reject')
                ->label('Tolak')
                ->color('danger')
                ->schema([Textarea::make('reason')->label('Alasan penolakan')->required()->minLength(3)->maxLength(5000)->rows(3)])
                ->modalHeading('Tolak permintaan transfer')
                ->modalSubmitActionLabel('Tolak transfer')
                ->visible(fn (PlayerTransfer $record): bool => $record->status === PlayerTransferStatus::Pending && PlayerTransferResource::canCreate())
                ->action(fn (PlayerTransfer $record, array $data, PlayerTransferService $service) => $service->reject($record, $data['reason'], $this->actor())),
            Action::make('cancel')
                ->label('Batalkan Permintaan')
                ->color('gray')
                ->schema([Textarea::make('reason')->label('Alasan pembatalan')->required()->minLength(3)->maxLength(5000)->rows(3)])
                ->modalHeading('Batalkan permintaan transfer')
                ->modalSubmitActionLabel('Batalkan permintaan')
                ->visible(fn (PlayerTransfer $record): bool => $record->status === PlayerTransferStatus::Pending && PlayerTransferResource::canCreate())
                ->action(fn (PlayerTransfer $record, array $data, PlayerTransferService $service) => $service->cancel($record, $data['reason'], $this->actor())),
        ];
    }

    private function actor(): LtsUser
    {
        $user = auth('lts')->user();

        if (! $user instanceof LtsUser || ! $user->is_active) {
            throw new AuthorizationException('Pengguna LTS tidak valid.');
        }

        return $user;
    }
}
