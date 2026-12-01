<?php

namespace App\Filament\Lts\Resources\Players\Tables;

use App\Filament\Lts\Resources\Players\PlayerResource;
use App\Models\Club;
use App\Models\Player;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PlayersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Pemain')->searchable()->sortable()->wrap(),
                TextColumn::make('date_of_birth')->label('Tanggal lahir')->date('d M Y')->sortable(),
                TextColumn::make('currentMembership.club.name')->label('Klub saat ini')->placeholder('Belum memiliki klub')->searchable(),
                TextColumn::make('is_active')->label('Status')->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('Status')->trueLabel('Aktif')->falseLabel('Nonaktif')->placeholder('Semua'),
                Filter::make('current_club')->label('Klub saat ini')->schema([
                    Select::make('club_id')->label('Klub')->searchable()
                        ->getSearchResultsUsing(fn (string $search): array => Club::query()->where('is_active', true)
                            ->where('name', 'like', '%' . addcslashes($search, '%_') . '%')->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                        ->getOptionLabelUsing(fn (?string $value): ?string => $value ? Club::query()->whereKey($value)->value('name') : null),
                ])->query(function (Builder $query, array $data): Builder {
                    return filled($data['club_id'] ?? null)
                        ? $query->whereHas('currentMembership', fn (Builder $membershipQuery): Builder => $membershipQuery->where('club_id', $data['club_id']))
                        : $query;
                }),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (Player $record): bool => PlayerResource::canEdit($record)),
            ])
            ->emptyStateHeading('Belum ada pemain')
            ->emptyStateDescription('Tambahkan identitas pemain secara mandiri; hubungan dengan Siswa bersifat opsional dan tidak dibuat otomatis.')
            ->defaultSort('name');
    }
}
