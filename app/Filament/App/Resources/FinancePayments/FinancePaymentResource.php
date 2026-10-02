<?php

namespace App\Filament\App\Resources\FinancePayments;

use App\Filament\App\Resources\TenantResource;
use App\Models\FinancePayment;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class FinancePaymentResource extends TenantResource
{
    protected static ?string $model = FinancePayment::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Keuangan';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Riwayat Pembayaran';

    protected static ?string $modelLabel = 'Riwayat Pembayaran';

    protected static ?string $pluralModelLabel = 'Riwayat Pembayaran';

    protected static string $viewPermission = 'finance_payment.view';

    protected static array $formFields = ['finance_bill_id' => ['type' => 'relation', 'model' => 'FinanceBill', 'display' => 'title'], 'payment_attempt_id' => ['type' => 'relation', 'model' => 'FinancePaymentAttempt', 'display' => 'external_reference'], 'amount_paid' => 'number', 'fee_amount' => 'number', 'paid_at' => 'datetime', 'settled_at' => 'datetime'];

    protected static array $tableFields = ['financeBill.title' => 'text', 'amount_paid' => 'text', 'paid_at' => 'datetime', 'settled_at' => 'datetime'];

    protected static array $filters = [];

    public static function table(Table $table): Table
    {
        return parent::table($table)->columns([
            TextColumn::make('financeBill.title')
                ->label('Tagihan')
                ->formatStateUsing(function (mixed $state, ?FinancePayment $record): string {
                    $title = $record?->financeBill?->title_id;
                    if ($title) {
                        return $title;
                    }

                    if (is_array($state)) {
                        return (string) ($state['id'] ?? $state['en'] ?? '');
                    }

                    if (is_string($state) && str_starts_with(trim($state), '{')) {
                        $decoded = json_decode($state, true);
                        if (is_array($decoded)) {
                            return (string) ($decoded['id'] ?? $decoded['en'] ?? $state);
                        }
                    }

                    return (string) $state;
                })
                ->searchable()
                ->sortable(),
            TextColumn::make('financeBill.student.name')
                ->label('Siswa')
                ->searchable()
                ->sortable(),
            TextColumn::make('amount_paid')
                ->label('Jumlah dibayar')
                ->formatStateUsing(fn (mixed $state): string => 'Rp' . number_format((float) $state, 0, ',', '.'))
                ->sortable(),
            TextColumn::make('paid_at')
                ->label('Tanggal pembayaran')
                ->dateTime('d M Y, H:i')
                ->timezone(fn (): string => static::tenantTimezone())
                ->sortable(),
            TextColumn::make('settled_at')
                ->label('Tanggal penyelesaian')
                ->dateTime('d M Y, H:i')
                ->timezone(fn (): string => static::tenantTimezone())
                ->placeholder('-')
                ->toggleable(isToggledHiddenByDefault: true)
                ->sortable(),
        ])
            ->filters([
                static::dateRangeFilter(),
            ])
            ->filtersFormColumns(1)
            ->filtersFormWidth(Width::Medium)
            ->poll('10s');
    }

    public static function dateRangeFilter(): Filter
    {
        return Filter::make('date_range')
            ->label('Range tanggal')
            ->schema([
                DatePicker::make('date_from')->label('Dari tanggal'),
                DatePicker::make('date_until')->label('Sampai tanggal')->afterOrEqual('date_from'),
            ])
            ->columns(2)
            ->query(fn (Builder $query, array $data): Builder => static::applyDateRangeFilter($query, $data))
            ->indicateUsing(fn (array $data): array => static::dateRangeIndicators($data));
    }

    /** @param array<string, mixed>|string|null $dateFrom */
    public static function applyDateRangeFilter(Builder $query, array | string | null $dateFrom, ?string $dateUntil = null): Builder
    {
        if (is_array($dateFrom)) {
            $data = $dateFrom;
            $dateFrom = $data['date_from'] ?? $data['from'] ?? null;
            $dateUntil = $data['date_until'] ?? $data['until'] ?? null;
        }

        $bounds = static::tenantUtcDateBounds($dateFrom, $dateUntil);

        return $query
            ->when($bounds['from'] !== null, fn (Builder $paymentQuery): Builder => $paymentQuery->where('paid_at', '>=', $bounds['from']))
            ->when($bounds['until'] !== null, fn (Builder $paymentQuery): Builder => $paymentQuery->where('paid_at', '<=', $bounds['until']));
    }

    /** @return array<int, string> */
    private static function dateRangeIndicators(array $data): array
    {
        $from = $data['date_from'] ?? null;
        $until = $data['date_until'] ?? null;

        if (blank($from) && blank($until)) {
            return [];
        }

        return ['Tanggal: ' . ($from ?: 'awal') . ' s/d ' . ($until ?: 'akhir')];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageFinancePayments::route('/'),
        ];
    }
}
