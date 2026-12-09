<?php

namespace App\Filament\Lts\Pages;

use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionTemplateFormat;
use App\Enums\CompetitionType;
use App\Enums\MatchEventType;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\CompetitionMatchResource;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionGroup;
use App\Models\CompetitionMatch;
use App\Models\CompetitionRoster;
use App\Models\LtsUser;
use App\Models\Venue;
use App\Services\CompetitionGroupService;
use App\Services\CompetitionLeagueScheduleService;
use App\Services\CompetitionMatchService;
use App\Services\MatchEventScoreProjection;
use App\Services\MatchEventService;
use App\Services\MatchResultService;
use App\Support\MatchResultFormSupport;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use UnitEnum;

class CompetitionLeague extends Page
{
    protected static ?string $slug = 'competition-league';

    protected static ?string $navigationLabel = 'Bagan Liga';

    protected static ?string $title = 'Bagan Liga';

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-table-cells';

    protected static string | UnitEnum | null $navigationGroup = 'Kompetisi';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.lts.pages.competition-league';

    #[Url(as: 'category')]
    public ?string $categoryId = null;

    #[Url(as: 'week')]
    public ?string $weekFilter = null;

    #[Url(as: 'team')]
    public ?string $teamFilter = null;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array<string, mixed>|null */
    public ?array $teamFilterData = [];

    public function mount(): void
    {
        $requestedCategory = request()->query('category');

        if (is_string($requestedCategory) && CompetitionCategory::query()
            ->whereKey($requestedCategory)
            ->whereHas('competition', fn (Builder $query): Builder => $query->where('type', CompetitionType::League->value))
            ->exists()) {
            $this->categoryId = $requestedCategory;
        }

        $this->form->fill(['categoryId' => $this->categoryId]);
        $this->teamFilterForm->fill(['teamFilter' => $this->teamFilter]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('categoryId')
                ->label('Kompetisi Liga dan kelompok usia')
                ->placeholder('Pilih kompetisi')
                ->options(fn (): array => $this->categoryOptions())
                ->searchable()
                ->native(false)
                ->live()
                ->afterStateUpdated(function (?string $state): void {
                    $this->categoryId = $state;
                    $this->weekFilter = null;
                    $this->teamFilter = null;
                    $this->teamFilterData = ['teamFilter' => null];
                }),
        ])->statePath('data');
    }

    public function teamFilterForm(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('teamFilter')
                ->label('Filter tim')
                ->placeholder('Semua tim')
                ->options(fn (): array => $this->selectedTeamOptions())
                ->searchable()
                ->native(false)
                ->live()
                ->afterStateUpdated(function (?string $state): void {
                    $this->teamFilter = $state;
                    $this->weekFilter = null;
                }),
        ])->statePath('teamFilterData');
    }

    public function updatedCategoryId(): void
    {
        $this->weekFilter = null;
        $this->teamFilter = null;
        $this->teamFilterData = ['teamFilter' => null];
    }

    public function updatedTeamFilter(): void
    {
        $this->weekFilter = null;
    }

    public function selectCategory(string $categoryId): void
    {
        abort_unless(CompetitionCategory::query()
            ->whereKey($categoryId)
            ->whereHas('competition', fn (Builder $query): Builder => $query->where('type', CompetitionType::League->value))
            ->exists(), 404);

        $this->categoryId = $categoryId;
        $this->weekFilter = null;
        $this->teamFilter = null;
        $this->teamFilterData = ['teamFilter' => null];
        $this->form->fill(['categoryId' => $categoryId]);
    }

    public function getViewData(): array
    {
        $categories = CompetitionCategory::query()
            ->whereHas('competition', fn (Builder $query): Builder => $query->where('type', CompetitionType::League->value))
            ->with(['competition', 'ageGroup', 'competitionTemplate'])
            ->withCount([
                'entries as approved_entries_count' => fn (Builder $query): Builder => $query->approved(),
                'matches as matches_count',
            ])
            ->orderBy('competition_id')->orderBy('sort_order')->get();
        $category = $categories->firstWhere('id', $this->categoryId);
        $groups = $category?->groups()
            ->with([
                'groupEntries.entry.tenant',
                'groupEntries.entry.tournamentTeam',
                'matches.homeEntry.tenant',
                'matches.homeEntry.tournamentTeam',
                'matches.awayEntry.tenant',
                'matches.awayEntry.tournamentTeam',
                'matches.result',
                'matches.venue',
            ])
            ->get() ?? collect();
        $unassignedMatches = collect();
        $standingsByGroup = collect();

        foreach ($groups as $group) {
            $standingsByGroup->put(
                (string) $group->getKey(),
                $category->standings()->where('competition_group_id', $group->getKey())
                    ->with('entry.tenant', 'entry.tournamentTeam')->orderBy('rank')->get(),
            );
        }

        if ($category !== null && $groups->isEmpty()) {
            $unassignedMatches = $category->matches()
                ->with(['homeEntry.tenant', 'homeEntry.tournamentTeam', 'awayEntry.tenant', 'awayEntry.tournamentTeam', 'result', 'venue'])
                ->orderBy('matchday')->orderBy('match_number')->get();
            $standingsByGroup->put('all', $category->standings()
                ->whereNull('competition_group_id')->with('entry.tenant', 'entry.tournamentTeam')->orderBy('rank')->get());
        }

        $allMatches = $groups->flatMap(fn ($group) => $group->matches)
            ->concat($unassignedMatches)->unique('id')->values();
        $teamOptions = $category === null ? [] : $this->teamOptions($category);
        $activeTeam = $this->teamFilter !== null && array_key_exists($this->teamFilter, $teamOptions)
            ? $this->teamFilter
            : null;
        $teamMatches = $activeTeam === null
            ? $allMatches
            : $allMatches->filter(fn (CompetitionMatch $match): bool => (string) $match->home_entry_id === $activeTeam
                || (string) $match->away_entry_id === $activeTeam);
        $weekOptions = ['all' => 'Semua pekan'];

        foreach ($teamMatches->pluck('matchday')->filter()->unique()->sort()->values() as $matchday) {
            $weekOptions[(string) $matchday] = 'Pekan ' . $matchday;
        }

        if ($teamMatches->contains(fn (CompetitionMatch $match): bool => $match->matchday === null)) {
            $weekOptions['undated'] = 'Pekan belum ditentukan';
        }

        $activeWeek = $this->weekFilter;
        if ($activeWeek === null || ! array_key_exists($activeWeek, $weekOptions)) {
            $activeWeek = (string) (array_key_first(array_slice($weekOptions, 1, preserve_keys: true)) ?? 'all');
        }
        $filterMatches = function (Collection $matches) use ($activeTeam, $activeWeek): Collection {
            return $matches->filter(function (CompetitionMatch $match) use ($activeTeam, $activeWeek): bool {
                $teamMatches = $activeTeam === null || (string) $match->home_entry_id === $activeTeam
                    || (string) $match->away_entry_id === $activeTeam;
                $weekMatches = match ($activeWeek) {
                    'all' => true,
                    'undated' => $match->matchday === null,
                    default => (string) $match->matchday === $activeWeek,
                };

                return $teamMatches && $weekMatches;
            })->values();
        };
        $matchesByGroup = $groups->mapWithKeys(fn ($group): array => [
            (string) $group->getKey() => $filterMatches($group->matches),
        ]);
        $filteredUnassignedMatches = $filterMatches($unassignedMatches);

        $approvedCount = $category?->entries()->approved()->count() ?? 0;
        $matchCount = $category?->matches()->count() ?? 0;
        $templateFormat = $category?->competitionTemplate?->format;
        $hasLeagueTemplate = in_array($templateFormat, [CompetitionTemplateFormat::LeagueSingleRound, CompetitionTemplateFormat::LeagueHomeAway], true)
            && $category?->competitionTemplate?->is_active;
        $actor = auth('lts')->user();
        $canManageGroups = $category !== null
            && $matchCount === 0
            && $category->competition->status === CompetitionStatus::Registration
            && $actor instanceof LtsUser
            && $actor->hasPermission('competitions.manage');
        $canGenerateGroups = $canManageGroups && $approvedCount >= 4;
        $unassignedApprovedEntries = ($category !== null && $groups->isNotEmpty() && $matchCount === 0)
            ? $category->entries()
                ->approved()
                ->whereDoesntHave('groupAssignment')
                ->with(['tenant', 'tournamentTeam'])
                ->orderBy('display_name')
                ->get()
            : collect();

        return [
            'categories' => $categories,
            'selectedCategory' => $category,
            'groups' => $groups,
            'unassignedMatches' => $filteredUnassignedMatches,
            'matchesByGroup' => $matchesByGroup,
            'standingsByGroup' => $standingsByGroup,
            'teamOptions' => $teamOptions,
            'activeTeam' => $activeTeam,
            'weekOptions' => $weekOptions,
            'activeWeek' => $activeWeek,
            'approvedCount' => $approvedCount,
            'hasLeagueTemplate' => $hasLeagueTemplate,
            'matchCount' => $matchCount,
            'canManageGroups' => $canManageGroups,
            'canGenerateGroups' => $canGenerateGroups,
            'unassignedApprovedEntries' => $unassignedApprovedEntries,
        ];
    }

    public static function canAccess(): bool
    {
        $actor = auth('lts')->user();

        return $actor instanceof LtsUser && $actor->is_active
            && ($actor->hasPermission('competitions.view') || $actor->hasPermission('competitions.manage')
                || $actor->hasPermission('matches.view') || $actor->hasPermission('matches.manage'));
    }

    /** @return array<string, string> */
    private function categoryOptions(): array
    {
        return CompetitionCategory::query()
            ->whereHas('competition', fn (Builder $query): Builder => $query->where('type', CompetitionType::League->value))
            ->with(['competition', 'ageGroup'])
            ->orderBy('competition_id')->orderBy('sort_order')->get()
            ->mapWithKeys(fn (CompetitionCategory $category): array => [
                (string) $category->getKey() => $category->competition->name . ' · ' . $category->ageGroup->name,
            ])->all();
    }

    /** @return array<string, string> */
    private function teamOptions(CompetitionCategory $category): array
    {
        return $category->entries()->approved()->with(['tenant', 'tournamentTeam'])
            ->orderBy('display_name')->get()
            ->mapWithKeys(fn (CompetitionEntry $entry): array => [(string) $entry->getKey() => $entry->participantLabel()])
            ->all();
    }

    /** @return array<string, string> */
    private function selectedTeamOptions(): array
    {
        if ($this->categoryId === null) {
            return [];
        }

        $category = CompetitionCategory::query()
            ->whereKey($this->categoryId)
            ->whereHas('competition', fn (Builder $query): Builder => $query->where('type', CompetitionType::League->value))
            ->first();

        return $category === null ? [] : $this->teamOptions($category);
    }

    public function generateSchedule(CompetitionLeagueScheduleService $service): void
    {
        $actor = $this->actor();
        abort_unless($actor->hasPermission('matches.manage'), 403);

        try {
            $created = $service->generate($this->selectedCategory(), $actor);
            Notification::make()->success()->title('Jadwal Liga berhasil dibuat')
                ->body("{$created} pertandingan telah dibuat sebagai draf.")->send();
        } catch (ValidationException $exception) {
            Notification::make()
                ->danger()
                ->title('Jadwal belum dapat dibuat')
                ->body(collect($exception->errors())->flatten()->implode(' '))
                ->send();
        }
    }

    public function generateScheduleAction(): Action
    {
        return Action::make('generateSchedule')
            ->label('Generate jadwal otomatis')
            ->icon('heroicon-o-sparkles')
            ->authorize(fn (): bool => auth('lts')->user()?->hasPermission('matches.manage') === true)
            ->requiresConfirmation()
            ->modalHeading('Generate jadwal Liga?')
            ->modalDescription(fn (array $arguments): string => ($arguments['scope'] ?? null) === 'groups'
                ? 'Buat jadwal Liga untuk semua grup sesuai susunan saat ini? Susunan grup dan jadwal tidak dapat digenerate ulang setelah dibuat.'
                : 'Buat jadwal Liga untuk semua tim yang sudah disetujui? Jadwal yang dibuat tidak dapat digenerate ulang.')
            ->modalSubmitActionLabel('Ya, buat jadwal')
            ->action(fn () => $this->generateSchedule(app(CompetitionLeagueScheduleService::class)));
    }

    public function clearGroupsAction(): Action
    {
        return Action::make('clearGroups')
            ->label('Hapus grup (1 klasemen)')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->authorize(fn (): bool => auth('lts')->user()?->hasPermission('competitions.manage') === true)
            ->requiresConfirmation()
            ->modalHeading('Hapus semua grup?')
            ->modalDescription('Semua grup akan dihapus dan kategori dikembalikan ke 1 klasemen Liga tanpa grup.')
            ->modalSubmitActionLabel('Ya, hapus grup')
            ->action(fn () => $this->clearGroups(app(CompetitionGroupService::class)));
    }

    public function generateGroupsAction(): Action
    {
        return Action::make('generateGroups')
            ->label('Generate grup otomatis')
            ->authorize(fn (): bool => $this->actor()->hasPermission('competitions.manage'))
            ->modalWidth('md')
            ->modalHeading('Generate grup Liga otomatis')
            ->modalDescription('Pilih jumlah grup. Sistem akan membuat grup dan membagikan seluruh tim yang disetujui secara otomatis.')
            ->modalSubmitActionLabel('Generate grup')
            ->schema(function (): array {
                $category = $this->selectedCategory();
                $approvedCount = $category->entries()->approved()->count();
                $maxGroups = max(2, min(12, intdiv($approvedCount, 2)));
                $options = [];

                for ($count = 2; $count <= $maxGroups; $count++) {
                    $minTeams = intdiv($approvedCount, $count);
                    $maxTeams = (int) ceil($approvedCount / $count);
                    $perGroupLabel = $minTeams === $maxTeams ? "{$minTeams} tim/grup" : "{$minTeams}–{$maxTeams} tim/grup";
                    $options[(string) $count] = "{$count} grup ({$perGroupLabel})";
                }

                return [
                    Select::make('group_count')
                        ->label('Jumlah grup')
                        ->options($options)
                        ->default((string) array_key_first($options))
                        ->selectablePlaceholder(false)
                        ->required()
                        ->helperText("Total tim disetujui saat ini: {$approvedCount} tim (minimal 2 tim per grup)."),
                    Toggle::make('shuffle')
                        ->label('Acak posisi tim otomatis')
                        ->default(true)
                        ->helperText('Jika aktif, urutan tim akan diacak sebelum dibagi ke grup. Anda tetap dapat mengatur ulang lewat drag & drop.'),
                ];
            })
            ->action(function (array $data): void {
                $actor = $this->actor();
                $category = $this->selectedCategory();

                $createdGroups = app(CompetitionGroupService::class)->autoGenerateGroups(
                    $category,
                    (int) ($data['group_count'] ?? 2),
                    (bool) ($data['shuffle'] ?? true),
                    $actor,
                );

                Notification::make()
                    ->success()
                    ->title($createdGroups->count() . ' grup berhasil dibuat')
                    ->body('Tarik dan lepas kartu tim antar grup jika ingin menyesuaikan pembagian tim.')
                    ->send();
            });
    }

    public function moveTeamToGroup(string $entryId, string $targetGroupId, ?int $targetPosition = null): void
    {
        $actor = $this->actor();
        abort_unless($actor->hasPermission('competitions.manage'), 403);

        $category = $this->selectedCategory();
        $entry = CompetitionEntry::query()
            ->where('competition_category_id', $category->getKey())
            ->findOrFail($entryId);
        $targetGroup = CompetitionGroup::query()
            ->where('competition_category_id', $category->getKey())
            ->findOrFail($targetGroupId);

        try {
            app(CompetitionGroupService::class)->moveEntryToGroup($entry, $targetGroup, $targetPosition, $actor);

            Notification::make()
                ->success()
                ->title('Tim dipindahkan')
                ->body($entry->participantLabel() . ' dipindahkan ke ' . $targetGroup->name . '.')
                ->send();
        } catch (ValidationException $exception) {
            Notification::make()
                ->danger()
                ->title('Gagal memindahkan tim')
                ->body(collect($exception->errors())->flatten()->implode(' '))
                ->send();
        }
    }

    public function clearGroups(CompetitionGroupService $service): void
    {
        $actor = $this->actor();
        abort_unless($actor->hasPermission('competitions.manage'), 403);

        try {
            $service->clearGroups($this->selectedCategory(), $actor);

            Notification::make()
                ->success()
                ->title('Grup dihapus')
                ->body('Kategori dikembalikan ke format 1 klasemen Liga tanpa grup.')
                ->send();
        } catch (ValidationException $exception) {
            Notification::make()
                ->danger()
                ->title('Grup tidak dapat dihapus')
                ->body(collect($exception->errors())->flatten()->implode(' '))
                ->send();
        }
    }

    public function matchInputAction(): Action
    {
        return $this->buildMatchInputAction('matchInput');
    }

    public function liveMatchInputAction(): Action
    {
        return $this->buildMatchInputAction('liveMatchInput');
    }

    private function buildMatchInputAction(string $name): Action
    {
        return Action::make($name)
            ->authorize(fn (array $arguments): bool => $this->canManageMatch($this->leagueMatch((string) $arguments['matchId'])))
            ->modalWidth('3xl')
            ->modalHeading(fn (array $arguments): string => $this->matchHeading($this->leagueMatch((string) $arguments['matchId'])))
            ->modalDescription(fn (array $arguments): string => $this->matchDescription($this->leagueMatch((string) $arguments['matchId'])))
            ->modalSubmitActionLabel(fn (array $arguments): string => $this->matchSubmitLabel($this->leagueMatch((string) $arguments['matchId'])))
            ->schema(fn (array $arguments): array => $this->matchInputSchema($this->leagueMatch((string) $arguments['matchId'])))
            ->fillForm(fn (array $arguments): array => $this->matchInputDefaults($this->leagueMatch((string) $arguments['matchId'])))
            ->action(function (
                array $data,
                array $arguments,
                CompetitionMatchService $matchService,
                MatchEventService $eventService,
                MatchEventScoreProjection $projection,
                MatchResultService $resultService,
            ): void {
                $match = $this->leagueMatch((string) $arguments['matchId']);
                $actor = $this->actor();

                if (in_array($match->status, [CompetitionMatchStatus::Draft, CompetitionMatchStatus::Postponed], true)) {
                    $venue = filled($data['venue_id'] ?? null)
                        ? Venue::query()->where('is_active', true)->findOrFail($data['venue_id'])
                        : null;
                    $schedule = $match->status === CompetitionMatchStatus::Draft ? 'schedule' : 'reschedule';
                    $matchService->{$schedule}(
                        $match,
                        $data['kickoff_date'] . ' ' . $data['kickoff_time'],
                        $venue,
                        isset($data['matchday']) ? (int) $data['matchday'] : $match->matchday,
                        $actor,
                    );

                    Notification::make()->success()->title('Jadwal pertandingan disimpan')->send();

                    return;
                }

                if ($match->status === CompetitionMatchStatus::Scheduled) {
                    $matchService->start($match, $actor);
                    Notification::make()->success()->title('Pertandingan dimulai')->body('Catat gol dan kartu di formulir ini.')->send();
                    $this->replaceMountedAction('liveMatchInput', ['matchId' => (string) $match->getKey()]);

                    return;
                }

                if ($match->status === CompetitionMatchStatus::Live) {
                    DB::transaction(function () use ($data, $match, $actor, $eventService, $matchService, $projection, $resultService): void {
                        $extraTimePlayed = (bool) ($data['extra_time_played'] ?? false);

                        foreach ($data['events'] ?? [] as $event) {
                            $minute = (int) $event['minute'];
                            $period = $event['period'] ?? 'regular_time';
                            [$minuteOffset, $periodLength, $requiresExtraTime] = match ($period) {
                                'regular_time' => [0, 90, false],
                                'extra_time_first' => [90, 15, true],
                                'extra_time_second' => [105, 15, true],
                                default => throw ValidationException::withMessages([
                                    'events' => 'Babak kejadian yang dipilih tidak valid.',
                                ]),
                            };

                            if (($requiresExtraTime && ! $extraTimePlayed) || $minute < 1 || $minute > $periodLength) {
                                throw ValidationException::withMessages([
                                    'events' => 'Menit kejadian harus berada dalam durasi babak yang dipilih. Aktifkan perpanjangan waktu untuk kejadian babak tambahan.',
                                ]);
                            }

                            $minute += $minuteOffset;
                            $stoppageMinute = filled($event['stoppage_minute'] ?? null)
                                ? (int) $event['stoppage_minute']
                                : null;

                            if ($stoppageMinute !== null && ($stoppageMinute < 1 || $stoppageMinute > 10)) {
                                throw ValidationException::withMessages([
                                    'events' => 'Tambahan menit kejadian harus antara 1 sampai 10 menit.',
                                ]);
                            }

                            $eventService->create($match, [
                                'type' => $event['type'],
                                'competition_entry_id' => $event['competition_entry_id'],
                                'primary_competition_roster_id' => $event['competition_roster_id'],
                                'secondary_competition_roster_id' => null,
                                'minute' => $minute,
                                'stoppage_minute' => $stoppageMinute,
                                'notes' => null,
                            ], $actor);
                        }

                        $matchService->end($match, $actor);
                        $goalScore = $projection->forMatch($match->fresh());
                        $resultTimes = $this->matchResultTimes($data, $match);
                        $draft = $resultService->saveDraft($match->fresh(), [
                            ...$resultTimes,
                            'home_score' => $goalScore['home_goals'],
                            'away_score' => $goalScore['away_goals'],
                            'extra_time_played' => $data['extra_time_played'] ?? false,
                            'penalties_played' => $data['penalties_played'] ?? false,
                            'home_penalty_score' => $data['home_penalty_score'] ?? null,
                            'away_penalty_score' => $data['away_penalty_score'] ?? null,
                            'evidence_path' => $data['evidence_path'] ?? null,
                        ], $actor);
                        $resultService->confirm($draft, $actor);
                    }, 3);

                    Notification::make()->success()->title('Hasil pertandingan dikonfirmasi')->send();

                    return;
                }

                if ($match->status === CompetitionMatchStatus::AwaitingResult) {
                    $resultTimes = $this->matchResultTimes($data, $match);
                    $draft = $resultService->saveDraft($match, [...$data, ...$resultTimes], $actor);
                    $resultService->confirm($draft, $actor);
                    Notification::make()->success()->title('Hasil pertandingan dikonfirmasi')->send();
                }
            });
    }

    public function matchOperationsUrl(CompetitionMatch $match): string
    {
        return CompetitionMatchResource::getUrl('operations', ['record' => $match], panel: 'lts');
    }

    public function participantLabel(?CompetitionEntry $entry): string
    {
        return $entry?->participantLabel() ?? 'Menunggu peserta';
    }

    /** @return list<Component> */
    private function matchInputSchema(CompetitionMatch $match): array
    {
        if (in_array($match->status, [CompetitionMatchStatus::Draft, CompetitionMatchStatus::Postponed], true)) {
            return [
                Grid::make(['default' => 1, 'sm' => 2])->schema([
                    DatePicker::make('kickoff_date')->label('Tanggal pertandingan')->native(false)
                        ->displayFormat('d M Y')->format('Y-m-d')->required(),
                    TimePicker::make('kickoff_time')->label('Jam mulai')->native(false)->seconds(false)
                        ->format('H:i')->required(),
                ]),
                Select::make('venue_id')->label('Venue')->options(fn (): array => Venue::query()
                    ->where('is_active', true)->orderBy('name')->limit(100)->pluck('name', 'id')->all())
                    ->searchable()->nullable(),
                TextInput::make('matchday')->label('Pekan')->numeric()->integer()->minValue(1)->nullable(),
            ];
        }

        if ($match->status === CompetitionMatchStatus::Scheduled) {
            return [
                Placeholder::make('scheduled_start_info')->label('Jadwal pertandingan')
                    ->content('Tanggal dan jam jadwal hanya sebagai acuan. Pertandingan bisa dimulai kapan saja.'),
            ];
        }

        if ($match->status === CompetitionMatchStatus::Live) {
            return [
                Repeater::make('events')->label('Kejadian pertandingan')
                    ->helperText('Tambahkan satu baris untuk setiap gol atau kartu, lalu tentukan tim, pemain, dan menit kejadian.')
                    ->schema([
                        Select::make('type')->label('Kejadian')->options([
                            MatchEventType::Goal->value => 'Gol',
                            MatchEventType::OwnGoal->value => 'Gol bunuh diri',
                            MatchEventType::YellowCard->value => 'Kartu kuning',
                            MatchEventType::RedCard->value => 'Kartu merah',
                        ])->required()->default(MatchEventType::Goal->value)->live()
                            ->afterStateUpdated(function (Set $set): void {
                                $set('competition_entry_id', null);
                                $set('competition_roster_id', null);
                            }),
                        Select::make('competition_entry_id')->label(fn (Get $get): string => $get('type') === MatchEventType::OwnGoal->value
                            ? 'Tim yang mendapat gol'
                            : 'Tim')->options([
                                (string) $match->home_entry_id => $match->homeEntry?->participantLabel() ?? 'Tim kandang',
                                (string) $match->away_entry_id => $match->awayEntry?->participantLabel() ?? 'Tim tandang',
                            ])->required()->live()->afterStateUpdated(fn (Set $set): mixed => $set('competition_roster_id', null)),
                        Select::make('competition_roster_id')->label(fn (Get $get): string => $get('type') === MatchEventType::Goal->value
                            ? 'Pencetak gol'
                            : ($get('type') === MatchEventType::OwnGoal->value ? 'Pemain pencetak gol bunuh diri' : 'Pemain penerima kartu'))
                            ->searchable()->required()->live()->disabled(fn (Get $get): bool => blank($get('competition_entry_id')))
                            ->options(fn (Get $get): array => $this->goalScorerOptions(
                                $match,
                                $this->eventPlayerEntryId($match, $get('type'), $get('competition_entry_id')),
                                '',
                                4,
                            ))
                            ->getSearchResultsUsing(fn (Get $get, string $search): array => $this->goalScorerOptions(
                                $match,
                                $this->eventPlayerEntryId($match, $get('type'), $get('competition_entry_id')),
                                $search,
                                50,
                            ))
                            ->getOptionLabelUsing(fn (Get $get, $value): ?string => $this->goalScorerLabel(
                                $match,
                                $this->eventPlayerEntryId($match, $get('type'), $get('competition_entry_id')),
                                $value,
                            )),
                        Select::make('period')->label('Babak')->options([
                            'regular_time' => 'Waktu normal (1–90 menit)',
                            'extra_time_first' => 'Perpanjangan 1 (15 menit)',
                            'extra_time_second' => 'Perpanjangan 2 (15 menit)',
                        ])->required()->default('regular_time'),
                        TextInput::make('minute')->label('Menit')->numeric()->integer()->minValue(1)->required()->live(onBlur: true),
                        TextInput::make('stoppage_minute')->label('Tambahan menit (opsional)')
                            ->numeric()->integer()->minValue(1)->maxValue(10)->live(onBlur: true),
                    ])->live()->defaultItems(0)->addActionLabel('Tambah gol atau kartu')->columns(2)->reorderable(false),
                MatchResultFormSupport::liveEventsPreview($match),
                Toggle::make('extra_time_played')->label('Ada perpanjangan waktu (2 × 15 menit)')->default(false)->live(),
                Toggle::make('penalties_played')->label('Ada adu penalti')->default(false)->live()
                    ->visible(fn (Get $get): bool => MatchResultFormSupport::penaltiesApplicable($match, $get, 'events'))
                    ->afterStateUpdated(function (Get $get, Set $set): void {
                        if (! $get('penalties_played')) {
                            $set('home_penalty_score', null);
                            $set('away_penalty_score', null);
                        }
                    }),
                TextInput::make('home_penalty_score')->label('Skor penalti kandang')->numeric()->integer()->minValue(0)
                    ->required(fn (Get $get): bool => (bool) $get('penalties_played'))
                    ->visible(fn (Get $get): bool => (bool) $get('penalties_played') && MatchResultFormSupport::penaltiesApplicable($match, $get, 'events')),
                TextInput::make('away_penalty_score')->label('Skor penalti tandang')->numeric()->integer()->minValue(0)
                    ->required(fn (Get $get): bool => (bool) $get('penalties_played'))
                    ->visible(fn (Get $get): bool => (bool) $get('penalties_played') && MatchResultFormSupport::penaltiesApplicable($match, $get, 'events')),
                FileUpload::make('evidence_path')->label('Foto bukti skor')->image()->disk('lts-private')
                    ->directory('competition-match-evidence')->visibility('private')
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(10240),
            ];
        }

        if ($match->status === CompetitionMatchStatus::AwaitingResult) {
            return [
                TextInput::make('home_score')->label('Skor kandang')->numeric()->integer()->minValue(0)->required(),
                TextInput::make('away_score')->label('Skor tandang')->numeric()->integer()->minValue(0)->required(),
                Toggle::make('extra_time_played')->label('Ada perpanjangan waktu (2 × 15 menit)')->default(false)->live(),
                Toggle::make('penalties_played')->label('Ada adu penalti')->default(false)->live()
                    ->afterStateUpdated(function (Get $get, Set $set): void {
                        if (! $get('penalties_played')) {
                            $set('home_penalty_score', null);
                            $set('away_penalty_score', null);
                        }
                    }),
                TextInput::make('home_penalty_score')->label('Skor penalti kandang')->numeric()->integer()->minValue(0)
                    ->required(fn (Get $get): bool => (bool) $get('penalties_played'))
                    ->visible(fn (Get $get): bool => (bool) $get('penalties_played')),
                TextInput::make('away_penalty_score')->label('Skor penalti tandang')->numeric()->integer()->minValue(0)
                    ->required(fn (Get $get): bool => (bool) $get('penalties_played'))
                    ->visible(fn (Get $get): bool => (bool) $get('penalties_played')),
                FileUpload::make('evidence_path')->label('Foto bukti skor')->image()->disk('lts-private')
                    ->directory('competition-match-evidence')->visibility('private')
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(10240),
                TextInput::make('discrepancy_reason')->label('Alasan perbedaan skor')->maxLength(5000),
                Textarea::make('notes')->label('Catatan hasil')->rows(2)->maxLength(5000),
            ];
        }

        return [Placeholder::make('match_status')->label('Status pertandingan')->content($match->status->getLabel())];
    }

    /** @return array<string, mixed> */
    private function matchInputDefaults(CompetitionMatch $match): array
    {
        if (in_array($match->status, [CompetitionMatchStatus::Draft, CompetitionMatchStatus::Postponed], true)) {
            return [
                'kickoff_date' => $match->kickoff_at?->toDateString(),
                'kickoff_time' => $match->kickoff_at?->format('H:i'),
                'venue_id' => $match->venue_id,
                'matchday' => $match->matchday,
            ];
        }

        if (in_array($match->status, [CompetitionMatchStatus::Live, CompetitionMatchStatus::AwaitingResult], true)) {
            $result = $match->result;
            $score = app(MatchEventScoreProjection::class)->forMatch($match);

            return [
                'home_score' => $result?->home_score ?? $score['home_goals'],
                'away_score' => $result?->away_score ?? $score['away_goals'],
                'extra_time_played' => $result?->extra_time_played ?? false,
                'penalties_played' => $result?->decision_method?->value === 'penalties',
                'home_penalty_score' => $result?->home_penalty_score,
                'away_penalty_score' => $result?->away_penalty_score,
                'evidence_path' => $result?->evidence_path,
                'discrepancy_reason' => $result?->discrepancy_reason,
                'notes' => $result?->notes,
            ];
        }

        return [];
    }

    /** @param array<string, mixed> $data
     * @return array{actual_started_at: string, actual_ended_at: string}
     */
    private function matchResultTimes(array $data, CompetitionMatch $match): array
    {
        $startedAt = $match->fresh()->actual_started_at;

        if ($startedAt === null) {
            throw ValidationException::withMessages(['actual_started_at' => 'Waktu mulai belum tercatat. Mulai pertandingan terlebih dahulu.']);
        }

        $extraTimeMinutes = ($data['extra_time_played'] ?? false) ? 30 : 0;
        $endedAt = $startedAt->copy()->addMinutes(90 + $extraTimeMinutes);

        return [
            'actual_started_at' => $startedAt->toDateTimeString(),
            'actual_ended_at' => $endedAt->toDateTimeString(),
        ];
    }

    public function canManageMatch(CompetitionMatch $match): bool
    {
        $actor = auth('lts')->user();

        if (! $actor instanceof LtsUser || ! $actor->is_active || ! $actor->hasPermission('competitions.manage')) {
            return false;
        }

        return match ($match->status) {
            CompetitionMatchStatus::Draft, CompetitionMatchStatus::Postponed => $actor->hasPermission('matches.manage'),
            CompetitionMatchStatus::Scheduled, CompetitionMatchStatus::Live => $actor->hasPermission('match-events.manage')
                && $actor->hasPermission('results.manage'),
            CompetitionMatchStatus::AwaitingResult => $actor->hasPermission('results.manage'),
            default => false,
        };
    }

    private function matchHeading(CompetitionMatch $match): string
    {
        return $this->participantLabel($match->homeEntry) . ' vs ' . $this->participantLabel($match->awayEntry);
    }

    private function matchDescription(CompetitionMatch $match): string
    {
        return match ($match->status) {
            CompetitionMatchStatus::Draft => 'Atur jadwal pertandingan ini.',
            CompetitionMatchStatus::Postponed => 'Pilih jadwal pengganti untuk pertandingan yang ditunda.',
            CompetitionMatchStatus::Scheduled => 'Mulai pertandingan kapan saja. Waktu jadwal tidak membatasi waktu mulai.',
            CompetitionMatchStatus::Live => 'Catat gol dan kartu. Waktu selesai dihitung otomatis dari durasi pertandingan.',
            CompetitionMatchStatus::AwaitingResult => 'Isi dan konfirmasi hasil pertandingan.',
            default => 'Pertandingan ini tidak dapat diubah.',
        };
    }

    private function matchSubmitLabel(CompetitionMatch $match): string
    {
        return match ($match->status) {
            CompetitionMatchStatus::Draft => 'Simpan jadwal',
            CompetitionMatchStatus::Postponed => 'Simpan jadwal baru',
            CompetitionMatchStatus::Scheduled => 'Mulai pertandingan',
            CompetitionMatchStatus::Live, CompetitionMatchStatus::AwaitingResult => 'Konfirmasi hasil',
            default => 'Tutup',
        };
    }

    /** @return array<string, string> */
    private function goalScorerOptions(CompetitionMatch $match, mixed $entryId, string $search, int $limit): array
    {
        if (! is_string($entryId) || ! in_array($entryId, [(string) $match->home_entry_id, (string) $match->away_entry_id], true)) {
            return [];
        }

        $rosters = CompetitionRoster::query()->verified()->where('competition_entry_id', $entryId);

        if (filled($search)) {
            $rosters->whereHas('student', fn (Builder $query): Builder => $query
                ->whereRaw('LOWER(name) LIKE ?', ['%' . mb_strtolower(addcslashes($search, '%_\\')) . '%']));
        }

        return $rosters->with('student')->orderBy('student_id')->limit($limit)->get()
            ->mapWithKeys(fn (CompetitionRoster $roster): array => [$roster->getKey() => $roster->studentName()])->all();
    }

    private function goalScorerLabel(CompetitionMatch $match, mixed $entryId, mixed $rosterId): ?string
    {
        if (! is_string($entryId) || ! is_string($rosterId)) {
            return null;
        }

        return CompetitionRoster::query()->verified()->whereKey($rosterId)->where('competition_entry_id', $entryId)
            ->with('student')->first()?->studentName();
    }

    private function eventPlayerEntryId(CompetitionMatch $match, mixed $type, mixed $entryId): mixed
    {
        if ($type !== MatchEventType::OwnGoal->value || ! is_string($entryId)) {
            return $entryId;
        }

        return match ($entryId) {
            (string) $match->home_entry_id => (string) $match->away_entry_id,
            (string) $match->away_entry_id => (string) $match->home_entry_id,
            default => null,
        };
    }

    private function selectedCategory(): CompetitionCategory
    {
        return CompetitionCategory::query()
            ->whereKey($this->categoryId)
            ->whereHas('competition', fn (Builder $query): Builder => $query->where('type', CompetitionType::League->value))
            ->with(['competition', 'competitionTemplate'])
            ->firstOrFail();
    }

    private function leagueMatch(string $matchId): CompetitionMatch
    {
        return CompetitionMatch::query()
            ->whereKey($matchId)
            ->where('competition_category_id', $this->selectedCategory()->getKey())
            ->whereNull('competition_round_id')
            ->with(['homeEntry.tenant', 'homeEntry.tournamentTeam', 'awayEntry.tenant', 'awayEntry.tournamentTeam', 'result'])
            ->firstOrFail();
    }

    private function actor(): LtsUser
    {
        $actor = auth('lts')->user();
        abort_unless($actor instanceof LtsUser && $actor->is_active, 403);

        return $actor;
    }
}
