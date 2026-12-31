<?php

namespace App\Filament\Lts\Pages;

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\CompetitionMatchResource;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionMatch;
use App\Models\LtsUser;
use App\Models\Venue;
use App\Services\FriendlyMatchService;
use App\Support\ActionRejectionNotice;
use App\Support\TenantTimezone;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class FriendlyMatches extends Page implements HasTable
{
    use InteractsWithTable;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'friendly-matches';

    protected static ?string $navigationLabel = 'Laga Persahabatan';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string | UnitEnum | null $navigationGroup = 'Kompetisi';

    protected static ?int $navigationSort = 8;

    protected static ?string $title = 'Laga Persahabatan';

    protected string $view = 'filament.lts.pages.friendly-matches';

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof LtsUser && $user->is_active && $user->hasAnyPermission('matches.view', 'matches.manage');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => CompetitionMatch::query()
                ->whereHas('category.competition', fn (Builder $query): Builder => $query->where('type', CompetitionType::Friendly))
                ->with(['category.competition', 'homeEntry.tenant', 'homeEntry.tournamentTeam', 'awayEntry.tenant', 'awayEntry.tournamentTeam', 'venue'])
                ->orderByRaw('CASE WHEN kickoff_at >= ? THEN 0 ELSE 1 END', [now()])
                ->orderByRaw('CASE WHEN kickoff_at >= ? THEN kickoff_at END ASC', [now()])
                ->orderByRaw('CASE WHEN kickoff_at < ? THEN kickoff_at END DESC', [now()])
                ->orderByDesc('created_at'))
            ->columns([
                TextColumn::make('category.competition.name')->label('Kompetisi')->searchable()->wrap(),
                TextColumn::make('category.name')->label('Kelompok usia')->wrap(),
                TextColumn::make('home_participant')
                    ->label('Kandang · Tim - SSB')
                    ->state(fn (CompetitionMatch $record): string => $record->homeEntry?->participantLabel() ?? 'Peserta belum ditentukan')
                    ->wrap(),
                TextColumn::make('away_participant')
                    ->label('Tandang · Tim - SSB')
                    ->state(fn (CompetitionMatch $record): string => $record->awayEntry?->participantLabel() ?? 'Peserta belum ditentukan')
                    ->wrap(),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('kickoff_at')->label('Jadwal (WIB)')->dateTime('d M Y H:i', TenantTimezone::DEFAULT)->placeholder('Belum dijadwalkan')->sortable(),
                TextColumn::make('venue.name')->label('Venue')->placeholder('Belum ditentukan')->wrap(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(CompetitionMatchStatus::class),
            ])
            ->recordActions([
                Action::make('operations')
                    ->label('Operasi')
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->url(fn (CompetitionMatch $record): string => CompetitionMatchResource::getUrl('operations', ['record' => $record], panel: 'lts')),
                Action::make('editDraft')
                    ->label('Ubah draf')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn (CompetitionMatch $record): bool => $record->status === CompetitionMatchStatus::Draft && auth('lts')->user()?->hasPermission('matches.manage'))
                    ->url(fn (CompetitionMatch $record): string => CompetitionMatchResource::getUrl('edit', ['record' => $record], panel: 'lts')),
            ])
            ->headerActions([
                self::createFriendlyMatchAction(),
            ])
            ->emptyStateHeading('Belum ada laga persahabatan')
            ->emptyStateDescription('Buat laga setelah kompetisi persahabatan, kategori, dan peserta yang disetujui tersedia.')
            ->defaultPaginationPageOption(25)
            ->paginated([10, 25, 50]);
    }

    private static function createFriendlyMatchAction(): Action
    {
        return Action::make('createFriendlyMatch')
            ->label('Buat Laga Persahabatan')
            ->icon(Heroicon::OutlinedPlus)
            ->visible(fn (): bool => auth('lts')->user()?->hasPermission('matches.manage') ?? false)
            ->modalHeading('Buat laga persahabatan')
            ->modalDescription('Pilih kompetisi dan peserta yang sudah disetujui. Laga akan dibuat sebagai pertandingan langsung tanpa grup atau babak.')
            ->modalWidth('4xl')
            ->schema([
                Select::make('competition_id')
                    ->label('Kompetisi Persahabatan')
                    ->required()
                    ->searchable()
                    ->live()
                    ->getSearchResultsUsing(fn (string $search): array => Competition::query()
                        ->where('type', CompetitionType::Friendly)
                        ->whereIn('status', [CompetitionStatus::Registration, CompetitionStatus::Active])
                        ->whereRaw('LOWER(name) LIKE ?', ['%' . mb_strtolower($search) . '%'])
                        ->orderBy('name')->limit(50)->get(['id', 'name', 'season_label'])
                        ->mapWithKeys(fn (Competition $competition): array => [$competition->getKey() => $competition->season_label
                            ? $competition->name . ' · ' . $competition->season_label
                            : $competition->name])->all())
                    ->getOptionLabelUsing(fn ($value): ?string => Competition::query()
                        ->where('type', CompetitionType::Friendly)
                        ->whereIn('status', [CompetitionStatus::Registration, CompetitionStatus::Active])
                        ->whereKey($value)->value('name'))
                    ->afterStateUpdated(function (Set $set): void {
                        $set('competition_category_id', null);
                        $set('home_entry_id', null);
                        $set('away_entry_id', null);
                    }),
                Select::make('competition_category_id')
                    ->label('Kelompok usia')
                    ->required()
                    ->searchable()
                    ->live()
                    ->disabled(fn (Get $get): bool => blank($get('competition_id')))
                    ->getSearchResultsUsing(fn (Get $get, string $search): array => CompetitionCategory::query()
                        ->where('competition_id', $get('competition_id'))
                        ->whereRaw('LOWER(name) LIKE ?', ['%' . mb_strtolower($search) . '%'])
                        ->orderBy('sort_order')->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                    ->getOptionLabelUsing(fn (Get $get, $value): ?string => CompetitionCategory::query()
                        ->where('competition_id', $get('competition_id'))->whereKey($value)->value('name'))
                    ->afterStateUpdated(function (Set $set): void {
                        $set('home_entry_id', null);
                        $set('away_entry_id', null);
                    }),
                Select::make('home_entry_id')
                    ->label('Peserta kandang')
                    ->required()
                    ->searchable()
                    ->live()
                    ->disabled(fn (Get $get): bool => blank($get('competition_category_id')))
                    ->getSearchResultsUsing(fn (Get $get, string $search): array => self::approvedEntryOptions($get, $search, $get('away_entry_id')))
                    ->getOptionLabelUsing(fn (Get $get, $value): ?string => self::approvedEntryLabel($get, $value))
                    ->afterStateUpdated(function (Set $set, Get $get, ?string $state): void {
                        if ($state !== null && $state === $get('away_entry_id')) {
                            $set('away_entry_id', null);
                        }
                    }),
                Select::make('away_entry_id')
                    ->label('Peserta tandang')
                    ->required()
                    ->searchable()
                    ->disabled(fn (Get $get): bool => blank($get('competition_category_id')))
                    ->getSearchResultsUsing(fn (Get $get, string $search): array => self::approvedEntryOptions($get, $search, $get('home_entry_id')))
                    ->getOptionLabelUsing(fn (Get $get, $value): ?string => self::approvedEntryLabel($get, $value)),
                TextInput::make('match_number')->label('Nomor pertandingan')->required()->integer()->minValue(1),
                DateTimePicker::make('kickoff_at')->label('Jadwal mulai (WIB)')->native(false)->seconds(false)->timezone(TenantTimezone::DEFAULT)->helperText('Waktu dalam WIB.'),
                Select::make('venue_id')
                    ->label('Venue')
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => Venue::query()->where('is_active', true)
                        ->whereRaw('LOWER(name) LIKE ?', ['%' . mb_strtolower($search) . '%'])
                        ->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                    ->getOptionLabelUsing(fn ($value): ?string => Venue::query()->where('is_active', true)->whereKey($value)->value('name')),
                Textarea::make('notes')->label('Catatan')->rows(3)->maxLength(10000)->columnSpanFull(),
            ])
            ->action(function (Action $action, array $data, FriendlyMatchService $service): void {
                $actor = auth('lts')->user();

                if (! $actor instanceof LtsUser) {
                    abort(403);
                }

                ActionRejectionNotice::guard($action, 'Laga persahabatan belum dapat dibuat', fn () => $service->create(
                    Competition::query()->whereKey($data['competition_id'])->firstOrFail(),
                    CompetitionCategory::query()->whereKey($data['competition_category_id'])->firstOrFail(),
                    CompetitionEntry::query()->whereKey($data['home_entry_id'])->firstOrFail(),
                    CompetitionEntry::query()->whereKey($data['away_entry_id'])->firstOrFail(),
                    (int) $data['match_number'],
                    $actor,
                    $data['kickoff_at'] ?? null,
                    filled($data['venue_id'] ?? null) ? Venue::query()->whereKey($data['venue_id'])->firstOrFail() : null,
                    $data['notes'] ?? null,
                ));

                Notification::make()->title('Laga persahabatan dibuat.')->success()->send();
            });
    }

    /** @return array<string, string> */
    private static function approvedEntryOptions(Get $get, string $search, ?string $excludeId): array
    {
        return CompetitionEntry::query()->where('competition_category_id', $get('competition_category_id'))
            ->where('status', CompetitionEntryStatus::Approved)
            ->when($excludeId !== null, fn (Builder $query): Builder => $query->whereKeyNot($excludeId))
            ->where(function ($query) use ($search): void {
                $pattern = '%' . mb_strtolower(addcslashes($search, '%_\\')) . '%';
                $query->whereRaw('LOWER(display_name) LIKE ?', [$pattern])
                    ->orWhereHas('tenant', fn ($tenant): mixed => $tenant->whereRaw('LOWER(name) LIKE ?', [$pattern]))
                    ->orWhereHas('tournamentTeam', fn ($team): mixed => $team->whereRaw('LOWER(name) LIKE ?', [$pattern]));
            })
            ->with(['tenant', 'tournamentTeam'])->orderBy('display_name')->limit(50)->get()
            ->mapWithKeys(fn (CompetitionEntry $entry): array => [$entry->getKey() => $entry->participantLabel()])
            ->all();
    }

    private static function approvedEntryLabel(Get $get, mixed $value): ?string
    {
        $entry = CompetitionEntry::query()->where('competition_category_id', $get('competition_category_id'))
            ->where('status', CompetitionEntryStatus::Approved)->with(['tenant', 'tournamentTeam'])->whereKey($value)->first();

        return $entry?->participantLabel();
    }
}
