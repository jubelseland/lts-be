<?php

namespace App\Support;

use Filament\Forms\Components\DatePicker;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;

/**
 * Instant "Periode" and date-range filters over a record's submission timestamp.
 */
class SubmittedPeriodFilters
{
    /**
     * @return array{0: SelectFilter, 1: Filter}
     */
    public static function make(string $column = 'created_at', string $periodLabel = 'Periode diajukan', string $fromLabel = 'Diajukan dari'): array
    {
        return [
            SelectFilter::make('period')->label($periodLabel)
                ->placeholder('Semua waktu')
                ->options([
                    'today' => 'Hari ini',
                    'last_7_days' => '7 hari terakhir',
                    'last_30_days' => '30 hari terakhir',
                    'this_month' => 'Bulan ini',
                ])
                ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                    'today' => $query->where($column, '>=', now(TenantTimezone::DEFAULT)->startOfDay()->utc()),
                    'last_7_days' => $query->where($column, '>=', now(TenantTimezone::DEFAULT)->subDays(6)->startOfDay()->utc()),
                    'last_30_days' => $query->where($column, '>=', now(TenantTimezone::DEFAULT)->subDays(29)->startOfDay()->utc()),
                    'this_month' => $query->where($column, '>=', now(TenantTimezone::DEFAULT)->startOfMonth()->utc()),
                    default => $query,
                }),
            Filter::make('submitted_range')
                ->label('Rentang tanggal')
                ->columnSpan(['md' => 2])
                ->columns(2)
                ->schema([
                    DatePicker::make('from')->label($fromLabel),
                    DatePicker::make('until')->label('Sampai tanggal'),
                ])
                ->query(fn (Builder $query, array $data): Builder => $query
                    ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->where($column, '>=', TenantTimezone::utcBounds($date, null, TenantTimezone::DEFAULT)['from']))
                    ->when($data['until'] ?? null, fn (Builder $query, string $date): Builder => $query->where($column, '<=', TenantTimezone::utcBounds(null, $date, TenantTimezone::DEFAULT)['until'])))
                ->indicateUsing(fn (array $data): array => array_values(array_filter([
                    filled($data['from'] ?? null) ? $fromLabel . ' ' . $data['from'] : null,
                    filled($data['until'] ?? null) ? 'Sampai ' . $data['until'] : null,
                ]))),
        ];
    }
}
