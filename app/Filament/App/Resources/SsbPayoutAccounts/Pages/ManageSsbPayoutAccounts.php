<?php

namespace App\Filament\App\Resources\SsbPayoutAccounts\Pages;

use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Resources\SsbPayoutAccounts\SsbPayoutAccountResource;
use App\Support\SsbWalletAccess;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class ManageSsbPayoutAccounts extends ManageTenantRecords
{
    protected static string $resource = SsbPayoutAccountResource::class;

    public function getSubheading(): string | Htmlable | null
    {
        return 'Rekening tujuan pencairan saldo dompet. Penarikan saldo selalu dikirim ke rekening utama.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('createAccount')
                ->label('Tambah Rekening')
                ->icon(Heroicon::OutlinedPlus)
                ->modalHeading('Tambah rekening pencairan')
                ->modalDescription('Dana ditransfer ke rekening ini.')
                ->modalSubmitActionLabel('Simpan rekening')
                ->schema(fn (): array => SsbPayoutAccountResource::accountFormFields(canChooseDefault: SsbPayoutAccountResource::getEloquentQuery()->exists()))
                ->visible(fn (): bool => SsbWalletAccess::canManage())
                ->action(fn (array $data) => SsbPayoutAccountResource::createAccount($data)),
        ];
    }
}
