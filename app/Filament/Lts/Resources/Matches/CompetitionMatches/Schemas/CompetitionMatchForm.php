<?php

namespace App\Filament\Lts\Resources\Matches\CompetitionMatches\Schemas;

use App\Enums\CompetitionMatchSlotSource;
use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionGroup;
use App\Models\CompetitionMatch;
use App\Models\CompetitionRound;
use App\Models\Venue;
use App\Support\TenantTimezone;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class CompetitionMatchForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Struktur pertandingan')
                ->description('Tentukan kompetisi, kelompok usia, serta grup atau babak tempat pertandingan ini dimainkan.')
                ->icon(Heroicon::OutlinedRectangleGroup)
                ->schema([
                    Grid::make(['default' => 1, 'md' => 2])->schema([
                        Select::make('competition_id')
                            ->label('Kompetisi')
                            ->searchable()->required()->live()
                            ->getSearchResultsUsing(fn (string $search): array => Competition::query()
                                ->whereIn('status', [CompetitionStatus::Registration, CompetitionStatus::Active])
                                ->whereRaw('LOWER(name) LIKE ?', [self::searchPattern($search)])
                                ->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                            ->getOptionLabelUsing(fn ($value): ?string => Competition::query()->whereKey($value)->value('name'))
                            ->afterStateUpdated(function (Set $set): void {
                                $set('competition_category_id', null);
                                $set('context_type', 'standalone');
                                $set('competition_group_id', null);
                                $set('competition_round_id', null);
                                $set('home_source_type', CompetitionMatchSlotSource::Direct->value);
                                $set('home_entry_id', null);
                                $set('home_source_match_id', null);
                                $set('away_source_type', CompetitionMatchSlotSource::Direct->value);
                                $set('away_entry_id', null);
                                $set('away_source_match_id', null);
                            })
                            ->disabled(fn (?CompetitionMatch $record): bool => $record !== null && $record->status !== CompetitionMatchStatus::Draft),
                        Select::make('competition_category_id')
                            ->label('Kelompok usia')
                            ->searchable()->required()->live()
                            ->getSearchResultsUsing(fn (string $search, Get $get): array => filled($get('competition_id'))
                                ? CompetitionCategory::query()->where('competition_id', $get('competition_id'))->where('is_active', true)
                                    ->whereRaw('LOWER(name) LIKE ?', [self::searchPattern($search)])->orderBy('sort_order')->limit(50)->pluck('name', 'id')->all()
                                : [])
                            ->getOptionLabelUsing(fn ($value): ?string => CompetitionCategory::query()->whereKey($value)->value('name'))
                            ->afterStateUpdated(function (Set $set): void {
                                $set('competition_group_id', null);
                                $set('competition_round_id', null);
                                $set('home_entry_id', null);
                                $set('away_entry_id', null);
                                $set('home_source_match_id', null);
                                $set('away_source_match_id', null);
                            })
                            ->disabled(fn (Get $get, ?CompetitionMatch $record): bool => blank($get('competition_id') ?? $record?->category?->competition_id)
                                || ($record !== null && $record->status !== CompetitionMatchStatus::Draft)),
                        Select::make('context_type')
                            ->label('Jenis konteks')
                            ->options(['standalone' => 'Tanpa grup/babak', 'group' => 'Grup', 'round' => 'Babak'])
                            ->default('standalone')->required()->live()
                            ->afterStateUpdated(function (Set $set, ?string $state): void {
                                $set('competition_group_id', null);
                                $set('competition_round_id', null);
                                if ($state !== 'round') {
                                    $set('home_source_type', CompetitionMatchSlotSource::Direct->value);
                                    $set('away_source_type', CompetitionMatchSlotSource::Direct->value);
                                    $set('home_source_match_id', null);
                                    $set('away_source_match_id', null);
                                }
                            })
                            ->disabled(fn (?CompetitionMatch $record): bool => $record !== null && $record->status !== CompetitionMatchStatus::Draft),
                        Select::make('competition_group_id')
                            ->label('Grup')
                            ->searchable()->required(fn (Get $get): bool => $get('context_type') === 'group')
                            ->getSearchResultsUsing(fn (string $search, Get $get): array => filled($get('competition_category_id'))
                                ? CompetitionGroup::query()->where('competition_category_id', $get('competition_category_id'))
                                    ->whereRaw('LOWER(name) LIKE ?', [self::searchPattern($search)])->orderBy('sort_order')->limit(50)->pluck('name', 'id')->all()
                                : [])
                            ->getOptionLabelUsing(fn ($value): ?string => CompetitionGroup::query()->whereKey($value)->value('name'))
                            ->afterStateUpdated(function (Set $set): void {
                                $set('home_entry_id', null);
                                $set('away_entry_id', null);
                            })
                            ->visible(fn (Get $get): bool => $get('context_type') === 'group')
                            ->disabled(fn (?CompetitionMatch $record): bool => $record !== null && $record->status !== CompetitionMatchStatus::Draft),
                        Select::make('competition_round_id')
                            ->label('Babak')
                            ->searchable()->required(fn (Get $get): bool => $get('context_type') === 'round')
                            ->getSearchResultsUsing(fn (string $search, Get $get): array => filled($get('competition_category_id'))
                                ? CompetitionRound::query()->where('competition_category_id', $get('competition_category_id'))
                                    ->whereRaw('LOWER(name) LIKE ?', [self::searchPattern($search)])->orderBy('sort_order')->limit(50)->get()
                                    ->mapWithKeys(fn (CompetitionRound $round): array => [$round->id => $round->name . ' (' . $round->sort_order . ')'])->all()
                                : [])
                            ->getOptionLabelUsing(fn ($value): ?string => ($round = CompetitionRound::query()->whereKey($value)->first()) ? $round->name . ' (' . $round->sort_order . ')' : null)
                            ->afterStateUpdated(function (Set $set): void {
                                $set('home_source_match_id', null);
                                $set('away_source_match_id', null);
                            })
                            ->visible(fn (Get $get): bool => $get('context_type') === 'round')
                            ->disabled(fn (?CompetitionMatch $record): bool => $record !== null && $record->status !== CompetitionMatchStatus::Draft),
                        TextInput::make('match_number')->label('Nomor pertandingan')->numeric()->integer()->minValue(1)->required()
                            ->disabled(fn (?CompetitionMatch $record): bool => $record !== null && $record->status !== CompetitionMatchStatus::Draft),
                    ]),
                ]),
            Section::make('Peserta')
                ->description('Pilih tim yang sudah disetujui, atau ambil pemenang/yang kalah dari pertandingan babak sebelumnya.')
                ->icon(Heroicon::OutlinedUserGroup)
                ->schema([
                    Grid::make(['default' => 1, 'md' => 2])->schema([
                        self::participantFields('home', 'Kandang'),
                        self::participantFields('away', 'Tandang'),
                    ]),
                ]),
            Section::make('Jadwal & catatan')
                ->description('Opsional pada draf. Waktu mulai wajib terisi saat pertandingan dijadwalkan.')
                ->icon(Heroicon::OutlinedCalendarDays)
                ->schema([
                    Grid::make(['default' => 1, 'md' => 3])->schema([
                        DateTimePicker::make('kickoff_at')->label('Waktu mulai (WIB)')->seconds(false)->timezone(TenantTimezone::DEFAULT)->helperText('Waktu dalam WIB.')->disabled(fn (?CompetitionMatch $record): bool => $record !== null && $record->status !== CompetitionMatchStatus::Draft),
                        Select::make('venue_id')->label('Venue')->searchable()->nullable()
                            ->getSearchResultsUsing(fn (string $search): array => Venue::query()->where('is_active', true)
                                ->whereRaw('LOWER(name) LIKE ?', [self::searchPattern($search)])->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                            ->getOptionLabelUsing(fn ($value): ?string => Venue::query()->whereKey($value)->value('name'))
                            ->disabled(fn (?CompetitionMatch $record): bool => $record !== null && $record->status !== CompetitionMatchStatus::Draft),
                        TextInput::make('matchday')->label('Pekan')->numeric()->integer()->minValue(1)->nullable()
                            ->disabled(fn (?CompetitionMatch $record): bool => $record !== null && $record->status !== CompetitionMatchStatus::Draft),
                        Textarea::make('notes')->label('Catatan')->rows(3)->maxLength(5000)->columnSpanFull()
                            ->disabled(fn (?CompetitionMatch $record): bool => $record !== null && $record->status !== CompetitionMatchStatus::Draft),
                    ]),
                    Hidden::make('status')->dehydrated(false),
                    Hidden::make('status_reason')->dehydrated(false),
                ]),
        ]);
    }

    private static function participantFields(string $side, string $label): Fieldset
    {
        return Fieldset::make($label)->columns(1)->schema([
            Select::make("{$side}_source_type")
                ->label('Sumber peserta')
                ->options(fn (Get $get): array => $get('context_type') === 'round'
                    ? CompetitionMatchSlotSource::options()
                    : [CompetitionMatchSlotSource::Direct->value => 'Pendaftaran langsung'])
                ->default(CompetitionMatchSlotSource::Direct->value)->required()->live()
                ->afterStateUpdated(fn (Set $set, string $state): mixed => $set($state === 'direct' ? "{$side}_source_match_id" : "{$side}_entry_id", null))
                ->disabled(fn (?CompetitionMatch $record): bool => $record !== null && $record->status !== CompetitionMatchStatus::Draft),
            Select::make("{$side}_entry_id")
                ->label('Pendaftaran disetujui')
                ->searchable()->required(fn (Get $get): bool => $get("{$side}_source_type") === 'direct')
                ->getSearchResultsUsing(fn (string $search, Get $get): array => self::entryResults($search, $get))
                ->getOptionLabelUsing(fn ($value): ?string => ($entry = CompetitionEntry::query()->with(['tenant', 'tournamentTeam'])->whereKey($value)->first())
                    ? $entry->participantLabel() : null)
                ->visible(fn (Get $get): bool => $get("{$side}_source_type") === 'direct')
                ->disabled(fn (Get $get, ?CompetitionMatch $record): bool => blank($get('competition_category_id'))
                    || ($record !== null && $record->status !== CompetitionMatchStatus::Draft)),
            Select::make("{$side}_source_match_id")
                ->label('Pertandingan sumber')
                ->searchable()->required(fn (Get $get): bool => in_array($get("{$side}_source_type"), ['winner', 'loser'], true))
                ->getSearchResultsUsing(fn (string $search, Get $get): array => self::sourceMatchOptions($get, $search))
                ->getOptionLabelUsing(fn ($value): ?string => self::sourceMatchLabel($value))
                ->visible(fn (Get $get): bool => in_array($get("{$side}_source_type"), ['winner', 'loser'], true))
                ->disabled(fn (Get $get, ?CompetitionMatch $record): bool => blank($get('competition_round_id'))
                    || ($record !== null && $record->status !== CompetitionMatchStatus::Draft)),
        ]);
    }

    /** @return array<string, string> */
    private static function entryResults(string $search, Get $get): array
    {
        if (blank($get('competition_category_id'))) {
            return [];
        }

        return CompetitionEntry::query()->with(['tenant', 'tournamentTeam'])->approved()
            ->where('competition_category_id', $get('competition_category_id'))
            ->where(function (Builder $query) use ($search): void {
                $normalizedSearch = '%' . mb_strtolower(addcslashes($search, '%_\\')) . '%';
                $query->whereRaw('LOWER(display_name) LIKE ?', [$normalizedSearch])
                    ->orWhereHas('tenant', fn (Builder $tenant): Builder => $tenant->whereRaw('LOWER(name) LIKE ?', [$normalizedSearch]))
                    ->orWhereHas('tournamentTeam', fn (Builder $team): Builder => $team->whereRaw('LOWER(name) LIKE ?', [$normalizedSearch]));
            })->orderBy('display_name')->limit(50)->get()
            ->mapWithKeys(fn (CompetitionEntry $entry): array => [$entry->id => $entry->participantLabel()])->all();
    }

    /** @return array<string, string> */
    private static function sourceMatchOptions(Get $get, string $search): array
    {
        $round = CompetitionRound::query()->whereKey($get('competition_round_id'))->first();
        if (! $round) {
            return [];
        }

        return CompetitionMatch::query()->with(['round', 'homeEntry.tenant', 'homeEntry.tournamentTeam', 'awayEntry.tenant', 'awayEntry.tournamentTeam'])
            ->where('status', '!=', CompetitionMatchStatus::Cancelled)
            ->where('competition_category_id', $round->competition_category_id)
            ->where('competition_round_id', '!=', $round->getKey())
            ->whereHas('round', fn (Builder $query): Builder => $query->where('sort_order', '<', $round->sort_order))
            ->where(function (Builder $query) use ($search): void {
                $pattern = '%' . mb_strtolower(addcslashes($search, '%_\\')) . '%';
                $query->whereRaw('CAST(match_number AS TEXT) LIKE ?', [$pattern])
                    ->orWhereHas('round', fn (Builder $roundQuery): Builder => $roundQuery->whereRaw('LOWER(name) LIKE ?', [$pattern]));
            })
            ->orderBy('match_number')->limit(50)->get()
            ->mapWithKeys(function (CompetitionMatch $match): array {
                $round = $match->round;
                if ($round === null) {
                    return [];
                }

                return [$match->id => 'Babak ' . $round->name . ' · Pertandingan #' . $match->match_number];
            })->all();
    }

    private static function sourceMatchLabel(mixed $value): ?string
    {
        $match = CompetitionMatch::query()->with('round')->whereKey($value)->first();

        if ($match?->round === null) {
            return null;
        }

        return 'Babak ' . $match->round->name . ' · Pertandingan #' . $match->match_number;
    }

    private static function searchPattern(string $search): string
    {
        return '%' . mb_strtolower(addcslashes($search, '%_\\')) . '%';
    }
}
