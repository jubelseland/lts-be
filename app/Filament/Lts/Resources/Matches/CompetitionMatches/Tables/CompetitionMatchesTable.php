<?php

namespace App\Filament\Lts\Resources\Matches\CompetitionMatches\Tables;

use App\Enums\CompetitionMatchSlotSource;
use App\Enums\CompetitionMatchStatus;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\CompetitionMatchResource;
use App\Models\Competition;
use App\Models\CompetitionMatch;
use App\Models\LtsUser;
use App\Models\Venue;
use App\Services\CompetitionMatchService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CompetitionMatchesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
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
                TextColumn::make('kickoff_at')->label('Kickoff')->dateTime('d M Y H:i')->sortable()->placeholder('Belum dijadwalkan'),
                TextColumn::make('venue.name')->label('Venue')->placeholder('—')->toggleable(),
            ])
            ->filters([
                Filter::make('competition')->label('Kompetisi')->schema([
                    Select::make('competition_id')->label('Kompetisi')->searchable()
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
                SelectFilter::make('competition_group_id')->label('Grup')->relationship('group', 'name')->searchable(),
                SelectFilter::make('competition_round_id')->label('Babak')->relationship('round', 'name')->searchable(),
                SelectFilter::make('status')->label('Status')->options(CompetitionMatchStatus::class),
                SelectFilter::make('venue_id')->label('Venue')->relationship('venue', 'name')->searchable(),
            ])
            ->recordActions([
                Action::make('operations')
                    ->label('Operasikan')
                    ->icon(Heroicon::OutlinedPlay)
                    ->url(fn (CompetitionMatch $record): string => CompetitionMatchResource::getUrl('operations', ['record' => $record]))
                    ->visible(fn (): bool => auth('lts')->user()?->hasAnyPermission('matches.view', 'matches.manage') === true),
                EditAction::make()->label('Ubah draf')->visible(fn (CompetitionMatch $record): bool => $record->status === CompetitionMatchStatus::Draft),
                Action::make('schedule')->label('Jadwalkan')->color('success')->schema(self::scheduleSchema())
                    ->visible(fn (CompetitionMatch $record): bool => $record->status === CompetitionMatchStatus::Draft && self::canManage())
                    ->action(function (CompetitionMatch $record, array $data, CompetitionMatchService $service): void {
                        $service->schedule($record, $data['kickoff_at'], filled($data['venue_id'] ?? null) ? Venue::query()->whereKey($data['venue_id'])->firstOrFail() : null, $data['matchday'] ?? null, self::actor());
                    }),
                Action::make('reschedule')->label('Atur ulang')->color('warning')->schema(self::scheduleSchema())
                    ->visible(fn (CompetitionMatch $record): bool => in_array($record->status, [CompetitionMatchStatus::Scheduled, CompetitionMatchStatus::Postponed], true) && self::canManage())
                    ->action(function (CompetitionMatch $record, array $data, CompetitionMatchService $service): void {
                        $service->reschedule($record, $data['kickoff_at'], filled($data['venue_id'] ?? null) ? Venue::query()->whereKey($data['venue_id'])->firstOrFail() : null, $data['matchday'] ?? null, self::actor());
                    }),
                Action::make('postpone')->label('Tunda')->color('warning')->schema([
                    Textarea::make('status_reason')->label('Alasan penundaan')->required()->minLength(3)->maxLength(5000)->rows(3),
                ])->visible(fn (CompetitionMatch $record): bool => $record->status === CompetitionMatchStatus::Scheduled && self::canManage())
                    ->action(fn (CompetitionMatch $record, array $data, CompetitionMatchService $service) => $service->postpone($record, $data['status_reason'], self::actor())),
                Action::make('cancel')->label('Batalkan')->color('danger')->schema([
                    Textarea::make('status_reason')->label('Alasan pembatalan')->required()->minLength(3)->maxLength(5000)->rows(3),
                ])->visible(fn (CompetitionMatch $record): bool => in_array($record->status, [CompetitionMatchStatus::Draft, CompetitionMatchStatus::Scheduled, CompetitionMatchStatus::Postponed], true) && self::canManage())
                    ->action(fn (CompetitionMatch $record, array $data, CompetitionMatchService $service) => $service->cancel($record, $data['status_reason'], self::actor())),
                Action::make('deleteDraft')->label('Hapus draf')->color('danger')->requiresConfirmation()
                    ->visible(fn (CompetitionMatch $record): bool => $record->status === CompetitionMatchStatus::Draft && self::canManage())
                    ->action(fn (CompetitionMatch $record, CompetitionMatchService $service) => $service->deleteDraft($record, self::actor())),
            ])
            ->defaultSort('kickoff_at', 'desc')
            ->paginated([10, 25, 50])
            ->emptyStateHeading('Belum ada pertandingan')
            ->emptyStateDescription('Buat draf pertandingan dari kategori kompetisi yang sedang menerima pendaftaran atau berjalan.');
    }

    /** @return list<DateTimePicker|Select|TextInput> */
    private static function scheduleSchema(): array
    {
        return [
            DateTimePicker::make('kickoff_at')->label('Waktu mulai')->seconds(false)->required(),
            Select::make('venue_id')->label('Venue')->options(fn (): array => Venue::query()->where('is_active', true)->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                ->searchable()->nullable(),
            TextInput::make('matchday')->label('Pekan')->numeric()->integer()->minValue(1)->nullable(),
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

    private static function canManage(): bool
    {
        return auth('lts')->user()?->hasPermission('matches.manage') ?? false;
    }

    private static function actor(): LtsUser
    {
        $user = auth('lts')->user();
        abort_unless($user instanceof LtsUser, 403);

        return $user;
    }
}
