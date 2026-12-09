<?php

namespace App\Filament\App\Resources\SsbWalletEntries;

use App\Filament\App\Resources\SsbWalletEntries\Pages\ListSsbWalletEntries;
use App\Filament\App\Resources\TenantResource;
use App\Models\SsbWalletEntry;
use App\Models\SsbWithdrawal;
use App\Services\SsbWithdrawalService;
use App\Support\RupiahFormatter;
use App\Support\SsbWalletAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * @extends TenantResource<SsbWalletEntry>
 */
class SsbWalletEntryResource extends TenantResource
{
    protected static ?string $model = SsbWalletEntry::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedWallet;

    protected static string | UnitEnum | null $navigationGroup = 'Dompet Digital';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Dompet Digital';

    protected static ?string $modelLabel = 'Mutasi dompet';

    protected static ?string $pluralModelLabel = 'Dompet Digital';

    protected static string $viewPermission = 'finance_payment.view';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('withdrawal'))
            ->columns([
                TextColumn::make('created_at')->label('Tanggal')->dateTime('d M Y, H:i')->timezone(fn (): string => static::tenantTimezone())->sortable(),
                TextColumn::make('source_type')->label('Jenis transaksi')->badge()
                    ->formatStateUsing(fn (string $state, SsbWalletEntry $record): string => $record->typeLabel())
                    ->color(fn (string $state): string => match ($state) {
                        SsbWalletEntry::SOURCE_WITHDRAWAL => 'warning',
                        SsbWalletEntry::SOURCE_WITHDRAWAL_REVERSAL => 'gray',
                        default => 'info',
                    }),
                TextColumn::make('description')->label('Keterangan')->wrap()->searchable(),
                TextColumn::make('amount')->label('Nominal')->alignEnd()
                    ->formatStateUsing(fn (int $state, SsbWalletEntry $record): string => ($record->direction === SsbWalletEntry::DIRECTION_CREDIT ? '+ ' : '− ') . RupiahFormatter::format($state))
                    ->color(fn (SsbWalletEntry $record): string => $record->direction === SsbWalletEntry::DIRECTION_CREDIT ? 'success' : 'danger'),
                TextColumn::make('balance_after')->label('Saldo setelahnya')->alignEnd()
                    ->formatStateUsing(fn (int $state): string => RupiahFormatter::format($state)),
                TextColumn::make('status')->label('Status')->badge()
                    ->state(fn (SsbWalletEntry $record): string => $record->statusLabel())
                    ->description(fn (SsbWalletEntry $record): ?string => $record->withdrawal?->status === SsbWithdrawal::STATUS_REJECTED
                        ? $record->withdrawal->rejection_reason
                        : null)
                    ->color(fn (string $state): string => match ($state) {
                        'Berhasil', 'Sudah ditransfer', 'Dikembalikan' => 'success',
                        'Ditolak' => 'danger',
                        'Menunggu transfer', 'Diproses' => 'warning',
                        default => 'gray',
                    }),
            ])
            ->filters([
                SelectFilter::make('source_type')->label('Jenis transaksi')->options([
                    SsbWalletEntry::SOURCE_STUDENT_PAYMENT => 'Pembayaran tagihan',
                    SsbWalletEntry::SOURCE_WITHDRAWAL => 'Penarikan saldo',
                    SsbWalletEntry::SOURCE_WITHDRAWAL_REVERSAL => 'Pengembalian saldo',
                ]),
                Filter::make('date_range')
                    ->label('Rentang tanggal')
                    ->schema([
                        DatePicker::make('from')->label('Dari tanggal')->native(false),
                        DatePicker::make('until')->label('Sampai tanggal')->native(false)->afterOrEqual('from'),
                    ])
                    ->columns(2)
                    ->columnSpan(['default' => 1, 'sm' => 2, 'lg' => 2])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('created_at', '<=', $date))),
            ], layout: FiltersLayout::AboveContent)
            ->filtersFormColumns(['default' => 1, 'sm' => 2, 'lg' => 3])
            ->deferFilters(false)
            ->recordActions([
                Action::make('detail')
                    ->label('Detail')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->iconButton()
                    ->color('gray')
                    ->modalHeading('Rincian dana masuk')
                    ->modalDescription(fn (SsbWalletEntry $record): string => $record->description)
                    ->modalWidth('2xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup')
                    ->visible(fn (SsbWalletEntry $record): bool => $record->source_type === SsbWalletEntry::SOURCE_STUDENT_PAYMENT && isset($record->meta['gross_amount']))
                    ->schema(fn (SsbWalletEntry $record): array => [
                        Grid::make(2)->schema(collect([
                            'Nominal tagihan (pokok)' => $record->meta['principal_amount'] ?? null,
                            'Total dibayar siswa' => $record->meta['gross_amount'] ?? null,
                            'MDR QRIS' => $record->meta['mdr_amount'] ?? null,
                            'Biaya platform' => $record->meta['platform_fee_amount'] ?? null,
                            'Biaya ditanggung siswa' => $record->meta['payer_fee_amount'] ?? null,
                            'Dana masuk dompet' => $record->amount,
                        ])->filter(fn (mixed $amount): bool => $amount !== null)
                            ->map(fn (mixed $amount, string $label): TextEntry => TextEntry::make($label)
                                ->label($label)
                                ->state(RupiahFormatter::format((int) $amount))
                                ->weight($label === 'Dana masuk dompet' ? 'bold' : null))
                            ->values()
                            ->all()),
                    ]),
                Action::make('viewProof')
                    ->label('Bukti transfer')
                    ->icon(Heroicon::OutlinedPhoto)
                    ->iconButton()
                    ->url(fn (SsbWalletEntry $record): string => route('app.ssb-withdrawal-proofs.download', ['withdrawal' => $record->withdrawal, 'inline' => 1]))
                    ->openUrlInNewTab()
                    ->visible(fn (SsbWalletEntry $record): bool => $record->isWithdrawalHold() && filled($record->withdrawal?->transfer_proof_path)),
                Action::make('cancel')
                    ->label('Batalkan')
                    ->color('danger')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->iconButton()
                    ->requiresConfirmation()
                    ->modalDescription('Saldo yang ditahan akan dikembalikan ke dompet.')
                    ->visible(fn (SsbWalletEntry $record): bool => $record->isWithdrawalHold()
                        && $record->withdrawal instanceof SsbWithdrawal
                        && $record->withdrawal->isRequested()
                        && SsbWalletAccess::canManage())
                    ->action(fn (SsbWalletEntry $record) => SsbWalletAccess::guarded(function () use ($record): void {
                        app(SsbWithdrawalService::class)->cancel(SsbWalletAccess::actor(), $record->withdrawal);
                        Notification::make()->success()->title('Penarikan dibatalkan')->body('Saldo dikembalikan ke dompet.')->send();
                    })),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Belum ada mutasi dompet')
            ->emptyStateDescription('Dana masuk setelah Platform memverifikasi pembayaran QRIS siswa.');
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
        return ['index' => ListSsbWalletEntries::route('/')];
    }
}
