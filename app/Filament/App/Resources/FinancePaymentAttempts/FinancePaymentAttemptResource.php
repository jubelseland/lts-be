<?php

namespace App\Filament\App\Resources\FinancePaymentAttempts;

use App\Filament\App\Resources\TenantResource;
use App\Models\FinanceBill;
use App\Models\FinancePaymentAttempt;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Support\RupiahFormatter;
use App\Support\StudentValueLabel;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * @extends TenantResource<FinancePaymentAttempt>
 */
class FinancePaymentAttemptResource extends TenantResource
{
    protected static ?string $model = FinancePaymentAttempt::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Keuangan';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Riwayat Pembayaran';

    protected static ?string $modelLabel = 'Pembayaran';

    protected static ?string $pluralModelLabel = 'Riwayat Pembayaran';

    protected static string $viewPermission = 'finance_payment.view';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('financeBill.student.name')->label('Siswa'),
            TextEntry::make('financeBill.title')->label('Tagihan'),
            TextEntry::make('financeBill.invoice_number')->label('Nomor invoice'),
            TextEntry::make('amount')
                ->label('Nominal')
                ->formatStateUsing(fn (mixed $state): string => 'Rp' . number_format((float) $state, 0, ',', '.')),
            TextEntry::make('paymentMethod.name')->label('Metode pembayaran')->badge(),
            TextEntry::make('status')
                ->label('Status')
                ->formatStateUsing(fn (?string $state): ?string => StudentValueLabel::status($state))
                ->badge(),
            TextEntry::make('external_reference')->label('Referensi eksternal')->placeholder('-'),
            TextEntry::make('gross_amount')
                ->label('Total dibayar siswa')
                ->state(fn (FinancePaymentAttempt $record): string => RupiahFormatter::format($record->grossAmount()))
                ->visible(fn (FinancePaymentAttempt $record): bool => $record->isPlatformQris()),
            TextEntry::make('mdr_amount')
                ->label('MDR QRIS')
                ->formatStateUsing(fn (int $state): string => RupiahFormatter::format($state))
                ->visible(fn (FinancePaymentAttempt $record): bool => $record->isPlatformQris()),
            TextEntry::make('platform_fee_amount')
                ->label('Fee platform')
                ->formatStateUsing(fn (int $state): string => RupiahFormatter::format($state))
                ->visible(fn (FinancePaymentAttempt $record): bool => $record->isPlatformQris()),
            TextEntry::make('net_amount')
                ->label('Masuk dompet SSB')
                ->state(fn (FinancePaymentAttempt $record): string => RupiahFormatter::format($record->netReceivedAmount()))
                ->visible(fn (FinancePaymentAttempt $record): bool => $record->isPlatformQris()),
            TextEntry::make('rejection_reason')
                ->label('Alasan penolakan')
                ->visible(fn (FinancePaymentAttempt $record): bool => filled($record->rejection_reason)),
            TextEntry::make('created_at')
                ->label('Diajukan pada')
                ->dateTime()
                ->timezone(fn (): string => static::tenantTimezone()),
            TextEntry::make('payment.settled_at')
                ->label('Diselesaikan pada')
                ->dateTime()
                ->timezone(fn (): string => static::tenantTimezone())
                ->placeholder('-'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('financeBill.student.student_code')
                    ->label('Kode siswa')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('financeBill.student.name')
                    ->label('Siswa')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('financeBill.title')
                    ->label('Tagihan')
                    ->state(fn (FinancePaymentAttempt $record): ?string => $record->financeBill?->title_id)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('financeBill.invoice_number')->label('Nomor invoice')->searchable()->sortable(),
                TextColumn::make('amount')
                    ->label('Nominal')
                    ->formatStateUsing(fn (mixed $state): string => 'Rp' . number_format((float) $state, 0, ',', '.'))
                    ->sortable(),
                TextColumn::make('paymentMethod.name')->label('Metode pembayaran')->badge(),
                TextColumn::make('status')
                    ->label('Status')
                    ->formatStateUsing(fn (?string $state): ?string => StudentValueLabel::status($state))
                    ->badge()
                    ->color(fn (?string $state): string => static::statusColor($state)),
                TextColumn::make('external_reference')
                    ->label('Referensi eksternal')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->label('Diajukan pada')
                    ->dateTime('d M Y, H:i')
                    ->timezone(fn (): string => static::tenantTimezone())
                    ->sortable(),
                TextColumn::make('id')
                    ->label('ID pembayaran')
                    ->searchable()
                    ->hidden(),
                TextColumn::make('payment.settled_at')
                    ->label('Diselesaikan pada')
                    ->dateTime('d M Y, H:i')
                    ->timezone(fn (): string => static::tenantTimezone())
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->groups([
                Group::make('financeBill.student.name')
                    ->label('Siswa')
                    ->collapsible()
                    ->titlePrefixedWithLabel(false),
            ])
            ->defaultGroup('financeBill.student.name')
            ->groupingSettingsHidden()
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'pending' => 'Menunggu',
                        'paid' => 'Lunas',
                        'failed' => 'Gagal',
                        'expired' => 'Kedaluwarsa',
                        'cancelled' => 'Dibatalkan',
                    ]),
                SelectFilter::make('payment_method_id')
                    ->label('Metode pembayaran')
                    ->options(fn (): array => PaymentMethod::query()
                        ->where('tenant_id', self::currentTenantId())
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->preload()
                    ->query(fn (Builder $query, array $data): Builder => static::applyPaymentMethodFilter($query, $data['value'] ?? null)),
                static::dateRangeFilter(),
            ])
            ->recordActions([
                ViewAction::make()
                    ->label('Detail')
                    ->icon(Heroicon::OutlinedEye)
                    ->iconButton()
                    ->tooltip('Lihat detail pembayaran'),
                Action::make('viewProof')
                    ->label('Lihat bukti')
                    ->icon(Heroicon::OutlinedPhoto)
                    ->iconButton()
                    ->tooltip('Lihat bukti pembayaran')
                    ->url(fn (FinancePaymentAttempt $record): string => route('app.finance-payment-proofs.download', ['attempt' => $record, 'inline' => 1]))
                    ->openUrlInNewTab()
                    ->visible(fn (FinancePaymentAttempt $record): bool => $record->isPlatformQris() && filled($record->proof_path)),
                Action::make('receipt')
                    ->label('Kwitansi')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->iconButton()
                    ->tooltip('Lihat kwitansi')
                    ->url(fn (FinancePaymentAttempt $record): string => route('finance-bills.receipt.pdf', ['bill' => $record->financeBill]))
                    ->openUrlInNewTab()
                    ->visible(function (FinancePaymentAttempt $record): bool {
                        $bill = $record->financeBill;

                        return $record->status === 'paid'
                            && $bill instanceof FinanceBill
                            && $bill->status === 'paid'
                            && static::canView($record);
                    }),
            ])
            ->poll('10s');
    }

    /** @return Builder<FinancePaymentAttempt> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with([
                'financeBill:id,student_id,invoice_number,title,status',
                'financeBill.student:id,student_code,name',
                'paymentMethod:id,name',
                'payment:id,payment_attempt_id,settled_at',
            ])
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->latest('created_at');
    }

    public static function statusColor(?string $status): string
    {
        return match ($status) {
            'paid' => 'success',
            'pending' => 'warning',
            'failed', 'cancelled' => 'danger',
            'expired' => 'gray',
            default => 'gray',
        };
    }

    public static function dateRangeFilter(): Filter
    {
        return Filter::make('date_range')
            ->label('Tanggal pengajuan')
            ->schema([
                DatePicker::make('date_from')->label('Dari tanggal')->native(false),
                DatePicker::make('date_until')->label('Sampai tanggal')->native(false)->afterOrEqual('date_from'),
            ])
            ->columns(1)
            ->query(fn (Builder $query, array $data): Builder => static::applyDateRangeFilter($query, $data));
    }

    /** @param array<string, mixed> $filters
     * @param  Builder<FinancePaymentAttempt>  $query
     * @return Builder<FinancePaymentAttempt>
     */
    public static function applyTableFiltersToQuery(Builder $query, array $filters): Builder
    {
        $query = $query->when(filled(data_get($filters, 'status.value')), fn (Builder $attemptQuery): Builder => $attemptQuery
            ->where('status', data_get($filters, 'status.value')));
        $query = static::applyPaymentMethodFilter($query, data_get($filters, 'payment_method_id.value'));

        $dateRange = data_get($filters, 'date_range', []);

        return static::applyDateRangeFilter($query, is_array($dateRange) ? $dateRange : []);
    }

    /**
     * @param  Builder<FinancePaymentAttempt>  $query
     * @return Builder<FinancePaymentAttempt>
     */
    public static function applyPaymentMethodFilter(Builder $query, ?string $paymentMethodId): Builder
    {
        if (blank($paymentMethodId)) {
            return $query;
        }

        return $query->whereHas('paymentMethod', /** @param Builder<PaymentMethod> $methodQuery */ fn (Builder $methodQuery): Builder => $methodQuery
            ->where('tenant_id', self::currentTenantId())
            ->whereKey($paymentMethodId));
    }

    /**
     * @param  Builder<FinancePaymentAttempt>  $query
     * @param  array<string, mixed>  $dateRange
     * @return Builder<FinancePaymentAttempt>
     */
    public static function applyDateRangeFilter(Builder $query, array $dateRange): Builder
    {
        return $query
            ->when(filled($dateRange['date_from'] ?? null), fn (Builder $attemptQuery): Builder => $attemptQuery->whereDate('created_at', '>=', $dateRange['date_from']))
            ->when(filled($dateRange['date_until'] ?? null), fn (Builder $attemptQuery): Builder => $attemptQuery->whereDate('created_at', '<=', $dateRange['date_until']));
    }

    private static function currentTenantId(): ?string
    {
        $user = auth()->user();

        return $user instanceof User ? (string) $user->tenant_id : null;
    }

    public static function getNavigationBadge(): ?string
    {
        $pendingCount = static::getEloquentQuery()->where('status', 'pending')->count();

        return $pendingCount > 0 ? (string) $pendingCount : null;
    }

    public static function getNavigationBadgeColor(): string | array | null
    {
        return 'warning';
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageFinancePaymentAttempts::route('/'),
        ];
    }
}
