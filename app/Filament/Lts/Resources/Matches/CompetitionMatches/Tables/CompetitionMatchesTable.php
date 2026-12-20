<?php

namespace App\Filament\Lts\Resources\Matches\CompetitionMatches\Tables;

use App\Enums\CompetitionMatchSlotSource;
use App\Enums\CompetitionMatchStatus;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\Actions\CompetitionMatchLifecycleActions;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\CompetitionMatchResource;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\Pages\ListCompetitionMatches;
use App\Models\Competition;
use App\Models\CompetitionMatch;
use App\Support\TenantTimezone;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;

class CompetitionMatchesTable
{
    public static function configure(Table $table): Table
    {
        $livewire = $table->getLivewire();
        $isCardView = $livewire instanceof ListCompetitionMatches && $livewire->isCardView();
        $pollsLive = $isCardView || ($livewire instanceof ListCompetitionMatches && $livewire->activeTab === 'live');

        return $table
            ->columns($isCardView ? self::cardColumns() : self::tableColumns())
            ->filters([
                Filter::make('competition')->label('Kompetisi')->schema([
                    Select::make('competition_id')->label('Kompetisi')->searchable()
                        ->options(fn (): array => Competition::query()->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                        ->getSearchResultsUsing(fn (string $search): array => Competition::query()
                            ->whereRaw('LOWER(name) LIKE ?', ['%' . mb_strtolower(addcslashes($search, '%_\\')) . '%'])
                            ->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                        ->getOptionLabelUsing(fn ($value): ?string => Competition::query()->whereKey($value)->value('name')),
                ])->query(fn (Builder $query, array $data): Builder => filled($data['competition_id'] ?? null)
                    ? $query->whereHas('category', fn (Builder $category): Builder => $category->where('competition_id', $data['competition_id'])) : $query),
                SelectFilter::make('age_group')->label('Kelompok usia')->relationship(
                    'category.ageGroup',
                    'name',
                    modifyQueryUsing: fn (Builder $query): Builder => $query->distinct(),
                )->searchable()->preload(),
                SelectFilter::make('competition_group_id')->label('Grup')->relationship('group', 'name')->searchable()->preload(),
                SelectFilter::make('competition_round_id')->label('Babak')->relationship('round', 'name')->searchable()->preload(),
                SelectFilter::make('venue_id')->label('Venue')->relationship('venue', 'name')->searchable()->preload(),
            ])
            ->filtersLayout(FiltersLayout::AboveContent)
            ->filtersFormColumns(['default' => 1, 'sm' => 2, 'lg' => 3, 'xl' => 6])
            ->deferFilters(false)
            ->recordActions([
                Action::make('operations')
                    ->label('Operasikan')
                    ->icon(Heroicon::OutlinedPlay)
                    ->color('primary')
                    ->iconButton()
                    ->tooltip('Buka operasi pertandingan')
                    ->url(fn (CompetitionMatch $record): string => CompetitionMatchResource::getUrl('operations', ['record' => $record]))
                    ->visible(fn (): bool => auth('lts')->user()?->hasAnyPermission('matches.view', 'matches.manage') === true),
                EditAction::make()->label('Ubah draf')->iconButton()->tooltip('Ubah draf pertandingan')
                    ->visible(fn (CompetitionMatch $record): bool => $record->status === CompetitionMatchStatus::Draft),
                CompetitionMatchLifecycleActions::schedule(),
                CompetitionMatchLifecycleActions::reschedule(),
                CompetitionMatchLifecycleActions::postpone(),
                CompetitionMatchLifecycleActions::cancel(),
                CompetitionMatchLifecycleActions::deleteDraft(),
            ])
            ->defaultSort('kickoff_at', 'desc')
            ->paginated($isCardView ? [6, 12, 24] : [10, 25, 50])
            ->defaultPaginationPageOption($isCardView ? 6 : 10)
            ->contentGrid($isCardView ? ['default' => 1, 'xl' => 2] : null)
            ->poll($pollsLive ? '10s' : null)
            ->emptyStateHeading('Belum ada pertandingan')
            ->emptyStateDescription('Pertandingan dibuat otomatis dari bagan kompetisi, baik CUP maupun liga.');
    }

    /** @return list<Column> */
    private static function tableColumns(): array
    {
        return [
            TextColumn::make('match_number')->label('No.')->sortable(),
            TextColumn::make('category.competition.name')->label('Kompetisi')->searchable()->toggleable(),
            TextColumn::make('category.name')->label('Kelompok usia')->searchable()->sortable(),
            TextColumn::make('context')->label('Konteks')->state(function (CompetitionMatch $record): string {
                if ($record->group !== null) {
                    return $record->group->name;
                }

                if ($record->round !== null) {
                    return 'Babak ' . $record->round->name;
                }

                return 'Mandiri';
            })->toggleable(),
            TextColumn::make('home_participant')->label('Kandang')->state(fn (CompetitionMatch $record): string => self::participantLabel($record, 'home'))
                ->wrap()->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('homeEntry', fn (Builder $entry): Builder => self::participantSearch($entry, $search))),
            TextColumn::make('away_participant')->label('Tandang')->state(fn (CompetitionMatch $record): string => self::participantLabel($record, 'away'))
                ->wrap()->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('awayEntry', fn (Builder $entry): Builder => self::participantSearch($entry, $search))),
            TextColumn::make('status')->label('Status')->badge()
                ->description(fn (CompetitionMatch $record): ?string => $record->status_reason),
            TextColumn::make('kickoff_at')->label('Kickoff (WIB)')->dateTime('d M Y H:i', TenantTimezone::DEFAULT)->sortable()->placeholder('Belum dijadwalkan'),
            TextColumn::make('venue.name')->label('Venue')->placeholder('—')->toggleable(),
        ];
    }

    /** @return list<Column|Stack> */
    private static function cardColumns(): array
    {
        return [
            Stack::make([
                ViewColumn::make('card')
                    ->label('Pertandingan')
                    ->view('filament.lts.resources.matches.competition-matches.monitor-card')
                    ->viewData(fn (CompetitionMatch $record, Component $livewire): array => [
                        'snapshot' => $livewire instanceof ListCompetitionMatches
                            ? $livewire->snapshotFor($record)
                            : [],
                    ])
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(
                        fn (Builder $match): Builder => $match
                            ->whereHas('homeEntry', fn (Builder $entry): Builder => self::participantSearch($entry, $search))
                            ->orWhereHas('awayEntry', fn (Builder $entry): Builder => self::participantSearch($entry, $search)),
                    )),
            ]),
        ];
    }

    private static function participantLabel(CompetitionMatch $record, string $side): string
    {
        $type = $record->{"{$side}_source_type"};
        if ($type === CompetitionMatchSlotSource::Direct) {
            $entry = $record->{"{$side}Entry"};

            return $entry ? $entry->participantLabel() : 'Peserta langsung tidak tersedia';
        }

        $sourceMatch = $record->{"{$side}SourceMatch"};
        $slotLabel = $type === CompetitionMatchSlotSource::Winner ? 'Pemenang' : 'Kalah';

        return $sourceMatch ? $slotLabel . ' — Pertandingan #' . $sourceMatch->match_number : $slotLabel . ' — sumber tidak tersedia';
    }

    private static function participantSearch(Builder $query, string $search): Builder
    {
        $pattern = '%' . addcslashes($search, '%_\\') . '%';

        return $query->where('display_name', 'like', $pattern)
            ->orWhereHas('tenant', fn (Builder $tenant): Builder => $tenant->where('name', 'like', $pattern))
            ->orWhereHas('tournamentTeam', fn (Builder $team): Builder => $team->where('name', 'like', $pattern));
    }
}
