<?php

namespace App\Filament\Lts\Resources\Entries\CompetitionEntries\Schemas;

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\TournamentTeam;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class CompetitionEntryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('competition_id')
                ->label('Kompetisi')
                ->required()
                ->searchable()
                ->live()
                ->disabled(fn (?CompetitionEntry $record): bool => $record !== null && $record->status !== CompetitionEntryStatus::Draft)
                ->getSearchResultsUsing(fn (string $search): array => Competition::query()
                    ->whereIn('status', [CompetitionStatus::Draft, CompetitionStatus::Registration])
                    ->where('name', 'like', "%{$search}%")
                    ->orderBy('name')
                    ->limit(50)
                    ->pluck('name', 'id')
                    ->all())
                ->getOptionLabelUsing(fn ($value): ?string => Competition::query()->whereKey($value)->value('name'))
                ->afterStateUpdated(function (Set $set): void {
                    $set('competition_category_id', null);
                    $set('tournament_team_id', null);
                }),
            Select::make('competition_category_id')
                ->label('Kelompok usia')
                ->required()
                ->searchable()
                ->disabled(fn (Get $get, ?CompetitionEntry $record): bool => blank($get('competition_id'))
                    || ($record !== null && $record->status !== CompetitionEntryStatus::Draft))
                ->getSearchResultsUsing(fn (Get $get, string $search): array => CompetitionCategory::query()
                    ->where('competition_id', $get('competition_id'))
                    ->where('is_active', true)
                    ->whereHas('ageGroup', fn (Builder $query): Builder => $query
                        ->where('is_active', true)
                        ->where('name', 'like', "%{$search}%"))
                    ->orderBy('sort_order')
                    ->with('ageGroup')
                    ->limit(50)
                    ->get()
                    ->mapWithKeys(fn (CompetitionCategory $category): array => [$category->getKey() => $category->ageGroup->name])
                    ->all())
                ->getOptionLabelUsing(fn ($value): ?string => CompetitionCategory::query()->with('ageGroup')->whereKey($value)->first()?->ageGroup?->name)
                ->afterStateUpdated(fn (Set $set): mixed => $set('tournament_team_id', null)),
            Select::make('tournament_team_id')
                ->label('Tim turnamen SSB')
                ->required()
                ->searchable()
                ->disabled(fn (Get $get, ?CompetitionEntry $record): bool => blank($get('competition_category_id'))
                    || ($record !== null && $record->status !== CompetitionEntryStatus::Draft))
                ->getSearchResultsUsing(function (Get $get, string $search): array {
                    $age = CompetitionCategory::query()
                        ->whereKey($get('competition_category_id'))
                        ->join('competition_age_groups', 'competition_categories.competition_age_group_id', '=', 'competition_age_groups.id')
                        ->value('competition_age_groups.age');

                    if ($age === null) {
                        return [];
                    }

                    $pattern = '%' . addcslashes($search, '%_') . '%';

                    return TournamentTeam::query()
                        ->with(['tenant', 'ageClass', 'squad.ageClass'])
                        ->where(function (Builder $query) use ($age): void {
                            $query
                                ->whereHas('ageClass', fn (Builder $ageQuery): Builder => $ageQuery->where('age', $age))
                                ->orWhereHas('squad.ageClass', fn (Builder $ageQuery): Builder => $ageQuery->where('age', $age));
                        })
                        ->where(function (Builder $query) use ($pattern): void {
                            $query
                                ->where('name', 'like', $pattern)
                                ->orWhereHas('tenant', fn (Builder $tenantQuery): Builder => $tenantQuery->where('name', 'like', $pattern))
                                ->orWhereHas('ageClass', fn (Builder $ageQuery): Builder => $ageQuery->where('name', 'like', $pattern))
                                ->orWhereHas('squad', fn (Builder $squadQuery): Builder => $squadQuery->where('name', 'like', $pattern));
                        })
                        ->orderBy('name')
                        ->limit(50)
                        ->get()
                        ->mapWithKeys(fn (TournamentTeam $team): array => [$team->getKey() => self::teamLabel($team)])
                        ->all();
                })
                ->getOptionLabelUsing(function (?string $value): ?string {
                    if (blank($value)) {
                        return null;
                    }

                    $team = TournamentTeam::query()->with(['tenant', 'ageClass', 'squad.ageClass'])->find($value);

                    return $team ? self::teamLabel($team) : null;
                })
                ->helperText('Tim dan seluruh siswanya diambil dari roster SSB sesuai kelompok usia.'),
            Textarea::make('admin_notes')
                ->label('Catatan admin')
                ->rows(3)
                ->maxLength(10000)
                ->disabled(fn (?CompetitionEntry $record): bool => $record !== null && $record->status !== CompetitionEntryStatus::Draft)
                ->columnSpanFull(),
            Textarea::make('rejection_reason')
                ->label('Alasan penolakan')
                ->disabled()
                ->dehydrated(false)
                ->visible(fn (?CompetitionEntry $record): bool => $record?->status === CompetitionEntryStatus::Rejected)
                ->columnSpanFull(),
            Textarea::make('withdrawal_reason')
                ->label('Alasan penarikan')
                ->disabled()
                ->dehydrated(false)
                ->visible(fn (?CompetitionEntry $record): bool => $record?->status === CompetitionEntryStatus::Withdrawn)
                ->columnSpanFull(),
            Textarea::make('disqualification_reason')
                ->label('Alasan diskualifikasi')
                ->disabled()
                ->dehydrated(false)
                ->visible(fn (?CompetitionEntry $record): bool => $record?->status === CompetitionEntryStatus::Disqualified)
                ->columnSpanFull(),
        ]);
    }

    private static function teamLabel(TournamentTeam $team): string
    {
        return $team->name . ' · ' . ($team->tenant?->name ?? 'SSB') . ' · ' . ($team->resolvedAgeClass()?->name ?? $team->squad?->name ?? 'Kelompok usia belum diatur');
    }
}
