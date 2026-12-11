<?php

namespace App\Filament\Platform\Resources\CompetitionPayments;

use App\Enums\CompetitionPaymentMethod;
use App\Enums\CompetitionPaymentStatus;
use App\Filament\Platform\Resources\CompetitionPayments\Pages\ListCompetitionPayments;
use App\Filament\Platform\Resources\PlatformResource;
use App\Models\Competition;
use App\Models\CompetitionPayment;
use App\Models\Tenant;
use App\Support\BasisPointFormatter;
use App\Support\RupiahFormatter;
use App\Support\SubmittedPeriodFilters;
use App\Support\TenantTimezone;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use UnitEnum;

class CompetitionPaymentResource extends PlatformResource
{
    protected static ?string $model = CompetitionPayment::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static string | UnitEnum | null $navigationGroup = 'Dompet & Pembayaran';

    protected static ?string $navigationLabel = 'Pembayaran Kompetisi';

    protected static ?string $modelLabel = 'pembayaran kompetisi';

    protected static ?string $pluralModelLabel = 'pembayaran kompetisi';

    protected static ?int $navigationSort = 6;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->description('Dana kompetisi masuk ke QRIS milik LTS, sehingga fee platform dicatat sebagai piutang platform kepada LTS. Hanya pembayaran terverifikasi yang dihitung pada total.')
            ->columns([
                TextColumn::make('paid_at')->label('Tanggal bayar')->dateTime('d M Y H:i')->timezone(TenantTimezone::DEFAULT)->sortable(),
                TextColumn::make('invoice.invoice_number')->label('Tagihan')->searchable(),
                TextColumn::make('invoice.entry.category.competition.name')->label('Kompetisi')->searchable()->wrap(),
                TextColumn::make('invoice.entry.tenant.name')->label('SSB')->searchable(),
                TextColumn::make('status')->label('Verifikasi')->badge(),
                TextColumn::make('method')->label('Metode')->badge(),
                TextColumn::make('gross_amount')->label('Total dibayar SSB')
                    ->state(fn (CompetitionPayment $record): string => RupiahFormatter::format($record->grossAmount())),
                TextColumn::make('mdr_amount')->label('MDR QRIS')
                    ->formatStateUsing(fn (int $state, CompetitionPayment $record): string => RupiahFormatter::format($state)
                        . ($record->mdr_basis_points !== null ? ' (' . BasisPointFormatter::format($record->mdr_basis_points) . ')' : ''))
                    ->summarize(static::verifiedSum('Total MDR')),
                TextColumn::make('platform_fee_amount')->label('Fee platform')
                    ->formatStateUsing(fn (int $state): string => RupiahFormatter::format($state))
                    ->summarize(static::verifiedSum('Fee platform terutang')),
                TextColumn::make('net_amount')->label('Diterima bersih LTS')
                    ->state(fn (CompetitionPayment $record): string => RupiahFormatter::format($record->netReceivedAmount())),
            ])
            ->deferFilters(false)
            ->filtersLayout(FiltersLayout::AboveContent)
            ->filtersFormColumns(['default' => 1, 'md' => 2, 'xl' => 4])
            ->filters([
                SelectFilter::make('tenant')
                    ->label('SSB')
                    ->placeholder('Semua SSB')
                    ->options(fn (): array => Tenant::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereHas('invoice.entry', fn (Builder $entry): Builder => $entry->where('tenant_id', $data['value']))
                        : $query),
                SelectFilter::make('method')->label('Metode')->placeholder('Semua metode')->options(CompetitionPaymentMethod::class),
                SelectFilter::make('competition')
                    ->label('Kompetisi')
                    ->placeholder('Semua kompetisi')
                    ->options(fn (): array => Competition::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereHas('invoice.entry.category', fn (Builder $category): Builder => $category->where('competition_id', $data['value']))
                        : $query),
                ...SubmittedPeriodFilters::make('paid_at', 'Periode bayar', 'Dibayar dari'),
            ])
            ->recordActions([
                Action::make('viewProof')
                    ->label('Lihat bukti')
                    ->icon(Heroicon::OutlinedPhoto)
                    ->url(fn (CompetitionPayment $record): string => route('platform.competition-payment-proofs.download', ['payment' => $record, 'inline' => 1]))
                    ->openUrlInNewTab()
                    ->visible(fn (CompetitionPayment $record): bool => filled($record->proof_path)),
            ])
            ->defaultSort('paid_at', 'desc')
            ->emptyStateHeading('Belum ada pembayaran kompetisi');
    }

    /** @return Builder<CompetitionPayment> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['invoice.entry.tenant:id,name', 'invoice.entry.category.competition:id,name']);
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
        return [
            'index' => ListCompetitionPayments::route('/'),
        ];
    }

    protected static function verifiedSum(string $label): Sum
    {
        return Sum::make('sum')
            ->label($label)
            ->query(fn (QueryBuilder $query): QueryBuilder => $query
                ->where('status', CompetitionPaymentStatus::Verified->value)
                ->whereNull('voided_at'))
            ->formatStateUsing(fn (mixed $state): string => RupiahFormatter::format((int) $state));
    }
}
