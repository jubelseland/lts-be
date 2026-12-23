<?php

namespace App\Filament\App\Resources\SsbPayoutAccounts;

use App\Filament\App\Resources\SsbPayoutAccounts\Pages\ManageSsbPayoutAccounts;
use App\Filament\App\Resources\TenantResource;
use App\Models\SsbPayoutAccount;
use App\Services\SsbWithdrawalService;
use App\Support\SsbBankCatalog;
use App\Support\SsbWalletAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * @extends TenantResource<SsbPayoutAccount>
 */
class SsbPayoutAccountResource extends TenantResource
{
    protected static ?string $model = SsbPayoutAccount::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    protected static string | UnitEnum | null $navigationGroup = 'Dompet Digital';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Rekening Pencairan';

    protected static ?string $modelLabel = 'Rekening pencairan';

    protected static ?string $pluralModelLabel = 'Rekening Pencairan';

    protected static string $viewPermission = 'finance_payment.view';

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::accountFormFields());
    }

    /**
     * @return array<int, mixed>
     */
    public static function accountFormFields(?string $currentBankName = null, bool $canChooseDefault = true): array
    {
        return [
            Select::make('bank_name')
                ->label('Nama bank')
                ->options(SsbBankCatalog::options($currentBankName))
                ->searchable()
                ->native(false)
                ->required(),
            TextInput::make('account_holder_name')
                ->label('Nama pemilik rekening')
                ->required()
                ->maxLength(150),
            TextInput::make('account_number')
                ->label('Nomor rekening')
                ->required()
                ->regex('/^[0-9 ]{5,40}$/')
                ->validationMessages(['regex' => 'Nomor rekening hanya boleh berisi angka (5-40 digit).'])
                ->maxLength(40),
            Toggle::make('is_default')
                ->label('Jadikan rekening utama')
                ->helperText('Penarikan otomatis dikirim ke rekening utama. Jika diaktifkan, rekening ini menggantikan rekening utama yang sekarang.')
                ->visible($canChooseDefault),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('bank_name')->label('Nama bank')->weight('semibold')->searchable(),
                TextColumn::make('account_holder_name')->label('Nama pemilik rekening')->searchable(),
                TextColumn::make('account_number')->label('Nomor rekening')
                    ->formatStateUsing(fn (string $state): string => '•••• ' . substr($state, -4)),
                IconColumn::make('is_default')->label('Rekening utama')->boolean(),
                TextColumn::make('updated_at')->label('Terakhir diperbarui')->dateTime('d M Y, H:i')->timezone(fn (): string => static::tenantTimezone())->sortable(),
            ])
            ->defaultSort('is_default', 'desc')
            ->recordActions([
                Action::make('setDefault')
                    ->label('Jadikan utama')
                    ->icon(Heroicon::OutlinedStar)
                    ->iconButton()
                    ->color('gray')
                    ->tooltip('Jadikan rekening utama')
                    ->visible(fn (SsbPayoutAccount $record): bool => ! $record->is_default && SsbWalletAccess::canManage())
                    ->action(fn (SsbPayoutAccount $record) => SsbWalletAccess::guarded(function () use ($record): void {
                        app(SsbWithdrawalService::class)->setDefaultPayoutAccount(SsbWalletAccess::actor(), $record);
                        Notification::make()->success()->title('Rekening utama diperbarui')->send();
                    })),
                Action::make('editAccount')
                    ->label('Ubah')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->iconButton()
                    ->tooltip('Ubah rekening pencairan')
                    ->visible(fn (): bool => SsbWalletAccess::canManage())
                    ->modalHeading('Ubah rekening pencairan')
                    ->modalDescription('Penarikan yang sudah diajukan tetap memakai data rekening saat pengajuan.')
                    ->modalSubmitActionLabel('Simpan perubahan')
                    ->fillForm(fn (SsbPayoutAccount $record): array => [
                        ...$record->only(['bank_name', 'account_number', 'account_holder_name']),
                        'is_default' => $record->is_default,
                    ])
                    ->schema(fn (SsbPayoutAccount $record): array => static::accountFormFields($record->bank_name, ! $record->is_default))
                    ->action(fn (array $data, SsbPayoutAccount $record) => SsbWalletAccess::guarded(function () use ($data, $record): void {
                        app(SsbWithdrawalService::class)->updatePayoutAccount(SsbWalletAccess::actor(), $record, $data, $data['is_default'] ?? null);
                        Notification::make()->success()->title('Rekening pencairan diperbarui')->send();
                    })),
                Action::make('deleteAccount')
                    ->label('Hapus')
                    ->icon(Heroicon::OutlinedTrash)
                    ->iconButton()
                    ->color('danger')
                    ->tooltip('Hapus rekening')
                    ->requiresConfirmation()
                    ->modalHeading('Hapus rekening pencairan?')
                    ->modalDescription('Penarikan yang sudah diajukan tidak terpengaruh. Jika ini rekening utama, rekening tertua lainnya menjadi utama.')
                    ->visible(fn (): bool => SsbWalletAccess::canManage())
                    ->action(fn (SsbPayoutAccount $record) => SsbWalletAccess::guarded(function () use ($record): void {
                        app(SsbWithdrawalService::class)->deletePayoutAccount(SsbWalletAccess::actor(), $record);
                        Notification::make()->success()->title('Rekening pencairan dihapus')->send();
                    })),
            ])
            ->emptyStateHeading('Belum ada rekening pencairan')
            ->emptyStateDescription('Wajib diisi. Saldo dompet tidak bisa ditarik sebelum rekening bank SSB ditambahkan.');
    }

    /**
     * @param  array{bank_name: string, account_number: string, account_holder_name: string, is_default?: bool}  $data
     */
    public static function createAccount(array $data): void
    {
        SsbWalletAccess::guarded(function () use ($data): void {
            app(SsbWithdrawalService::class)->createPayoutAccount(SsbWalletAccess::actor(), $data, (bool) ($data['is_default'] ?? false));
            Notification::make()->success()->title('Rekening pencairan ditambahkan')->send();
        });
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ManageSsbPayoutAccounts::route('/')];
    }
}
