<?php

namespace App\Filament\Lts\Resources\Cms\Tables;

use App\Enums\CmsPublicationStatus;
use App\Support\TenantTimezone;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class CmsTableFilters
{
    /**
     * Status tayang yang sama dengan lencana pada tabel: Terbit, Terjadwal, Draft, atau Arsip.
     */
    public static function publicationState(): SelectFilter
    {
        return SelectFilter::make('publication_state')
            ->label('Status tayang')
            ->options([
                'published' => 'Terbit',
                'scheduled' => 'Terjadwal',
                'draft' => 'Draft',
                'archived' => 'Arsip',
            ])
            ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                'published' => $query->published(),
                'scheduled' => $query->scheduled(),
                'draft' => $query->where('status', CmsPublicationStatus::Draft->value),
                'archived' => $query->where('status', CmsPublicationStatus::Archived->value),
                default => $query,
            });
    }

    /**
     * Rentang tanggal pada kolom yang ditentukan, dengan indikator filter aktif.
     */
    public static function dateRange(string $name, string $column, string $label): Filter
    {
        return Filter::make($name)
            ->schema([
                DatePicker::make('from')->label($label . ' dari')->native(false),
                DatePicker::make('until')->label($label . ' sampai')->native(false),
            ])
            ->query(fn (Builder $query, array $data): Builder => $query
                ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->where($column, '>=', Carbon::parse($date, TenantTimezone::DEFAULT)->startOfDay()->utc()))
                ->when($data['until'] ?? null, fn (Builder $query, string $date): Builder => $query->where($column, '<=', Carbon::parse($date, TenantTimezone::DEFAULT)->endOfDay()->utc())))
            ->indicateUsing(function (array $data) use ($label): array {
                $indicators = [];

                if ($data['from'] ?? null) {
                    $indicators[] = $label . ' dari ' . Carbon::parse($data['from'])->translatedFormat('d M Y');
                }

                if ($data['until'] ?? null) {
                    $indicators[] = $label . ' sampai ' . Carbon::parse($data['until'])->translatedFormat('d M Y');
                }

                return $indicators;
            });
    }
}
