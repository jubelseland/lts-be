<?php

namespace App\Filament\Lts\Pages;

use App\Enums\CompetitionBracketStatus;
use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionRoundKind;
use App\Enums\CompetitionStatus;
use App\Filament\Concerns\AdvancesCompetitionStatus;
use App\Filament\Concerns\ManagesScheduledMatches;
use App\Models\Competition;
use App\Models\CompetitionBracket as CompetitionBracketRecord;
use App\Models\CompetitionCategory;
use App\Models\CompetitionMatch as CompetitionMatchRecord;
use App\Models\LtsUser;
use App\Models\Venue;
use App\Services\CompetitionBracketService;
use App\Services\CompetitionLifecycleService;
use App\Services\CompetitionMatchService;
use App\Services\MatchEventScoreProjection;
use App\Services\MatchEventService;
use App\Services\MatchResultService;
use App\Support\CompetitionCategoryStepGuide;
use App\Support\CompetitionStartReadiness;
use App\Support\MatchResultFormSupport;
use App\Support\TenantTimezone;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use UnitEnum;

class CompetitionBracket extends Page
{
    use AdvancesCompetitionStatus;
    use ManagesScheduledMatches;

    protected static ?string $slug = 'competition-bracket';

    protected static ?string $navigationLabel = 'Bagan Knockout';

    protected static ?string $title = 'Bagan Knockout';

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static string | UnitEnum | null $navigationGroup = 'Kompetisi';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.lts.pages.competition-bracket';

    #[Url(as: 'category')]
    public ?string $categoryId = null;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $requestedCategory = request()->query('category');
        if (is_string($requestedCategory) && CompetitionCategory::query()->whereKey($requestedCategory)->exists()) {
            $this->categoryId = $requestedCategory;
        }

        $this->form->fill(['categoryId' => $this->categoryId]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('categoryId')
                ->label('Kompetisi dan kelompok usia')
                ->placeholder('Pilih kelompok usia')
                ->options(fn (): array => $this->categoryOptions())
                ->searchable()
                ->native(false)
                ->live()
                ->afterStateUpdated(function (?string $state): void {
                    $this->categoryId = $state;
                }),
        ])->statePath('data');
    }

    public function selectCategory(string $categoryId): void
    {
        abort_unless(CompetitionCategory::query()
            ->whereKey($categoryId)
            ->withBracketFormat()
            ->exists(), 404);

        $this->categoryId = $categoryId;
        $this->form->fill(['categoryId' => $categoryId]);
    }

    public function openStartTaskCategoryId(string $task): ?string
    {
        return in_array($task, [CompetitionStartReadiness::CREATE_BRACKET, CompetitionStartReadiness::LOCK_BRACKET], true) ? $this->categoryId : null;
    }

    public function statusCompetition(): ?Competition
    {
        return blank($this->categoryId) ? null : CompetitionCategory::query()->whereKey($this->categoryId)->first()?->competition;
    }

    public function getViewData(): array
    {
        $categories = CompetitionCategory::query()
            ->withBracketFormat()
            ->with(['competition', 'ageGroup', 'bracket.template'])
            ->withCount(['entries as approved_entries_count' => fn ($query) => $query->approved()])
            ->orderBy('competition_id')->orderBy('sort_order')->get();
        $category = $categories->firstWhere('id', $this->categoryId);
        $bracket = $category?->bracket;
        $ties = $bracket?->ties()
            ->with(['round', 'homeEntry.tenant', 'awayEntry.tenant', 'winnerEntry', 'matches.result', 'matches.venue', 'matches.bracketTie.bracket'])
            ->get() ?? collect();
        $thirdPlaceTie = $ties->first(fn ($tie): bool => $tie->round->kind === CompetitionRoundKind::Placement);
        $rounds = $ties->filter(fn ($tie): bool => $tie->round->kind === CompetitionRoundKind::Knockout)
            ->sortBy(fn ($tie): string => sprintf('%03d-%05d', $tie->round->sort_order, $tie->tie_number))
            ->groupBy(fn ($tie): string => $tie->round->name);
        $openingPositions = $bracket?->ties()->whereHas('round', fn ($query) => $query->where('sort_order', 1))
            ->orderBy('tie_number')->get()->flatMap(fn ($tie): array => [$tie->home_entry_id, $tie->away_entry_id])->values()->all() ?? [];

        return [
            'guideSteps' => $category === null ? [] : app(CompetitionCategoryStepGuide::class)->steps($category),
            'guidePageUrl' => static::getUrl(panel: 'lts'),
            'isTwoPhase' => $category?->format()?->hasTwoPhases() === true,
            'firstPhaseName' => $category?->format()?->firstPhaseName() ?? 'liga',
            'secondPhaseName' => $category?->format()?->secondPhaseName() ?? 'playoff',
            'leaguePageUrl' => $category === null ? null : CompetitionLeague::getUrl(['category' => $category->getKey()], panel: 'lts'),
            'categories' => $categories,
            'selectedCategory' => $category,
            'bracket' => $bracket,
            'canReopenBracket' => $bracket !== null && app(CompetitionBracketService::class)->canReopen($bracket),
            'rounds' => $rounds,
            'thirdPlaceTie' => $thirdPlaceTie,
            'tieProgress' => [
                'total' => $ties->count(),
                'completed' => $ties->whereNotNull('winner_entry_id')->count(),
            ],
            'champion' => $category?->champion,
            'openingPositions' => $openingPositions,
            'entryNames' => $bracket?->category->entries()->approved()->get(['id', 'display_name'])
                ->mapWithKeys(fn ($entry): array => [(string) $entry->getKey() => $entry->display_name])->all() ?? [],
        ];
    }

    public static function canAccess(): bool
    {
        $actor = auth('lts')->user();

        return $actor instanceof LtsUser && $actor->is_active
            && ($actor->hasPermission('competitions.view') || $actor->hasPermission('competitions.manage'));
    }

    /** @return array<string, string> */
    private function categoryOptions(): array
    {
        return CompetitionCategory::query()
            ->withBracketFormat()
            ->with(['competition', 'ageGroup'])
            ->orderBy('competition_id')->orderBy('sort_order')->get()
            ->mapWithKeys(fn (CompetitionCategory $category): array => [
                (string) $category->getKey() => $category->competition->name . ' · ' . $category->ageGroup->name,
            ])->all();
    }

    public function generate(CompetitionBracketService $service): void
    {
        $actor = $this->actor();
        $category = $this->selectedCategory();
        $service->generate($category, $actor);
        Notification::make()->success()->title('Bagan CUP berhasil dibuat')->send();
    }

    /** @param list<?string> $positions */
    public function reorder(array $positions, CompetitionBracketService $service): void
    {
        $bracket = $this->selectedBracket();
        $service->reorder($bracket, $positions, $this->actor());
        Notification::make()->success()->title('Susunan bagan diperbarui')->send();
    }

    public function lock(CompetitionBracketService $service, CompetitionLifecycleService $lifecycle): void
    {
        $bracket = $service->lock($this->selectedBracket(), $this->actor());
        $competition = $bracket->category()->firstOrFail()->competition()->firstOrFail();

        if ($competition->status !== CompetitionStatus::Registration) {
            Notification::make()->success()->title('Bagan dikunci')->send();

            return;
        }

        try {
            $lifecycle->transition($competition, CompetitionStatus::Active);
        } catch (ValidationException $exception) {
            Notification::make()->success()->title('Bagan dikunci')->send();
            Notification::make()
                ->warning()
                ->title('Status kompetisi belum berubah menjadi Berjalan')
                ->body((string) collect($exception->errors())->flatten()->first())
                ->send();

            return;
        }

        Notification::make()
            ->success()
            ->title('Bagan dikunci dan kompetisi kini Berjalan')
            ->send();
    }

    public function reopen(CompetitionBracketService $service): void
    {
        $service->reopen($this->selectedBracket(), $this->actor());
        Notification::make()->warning()->title('Bagan dibuka kembali')->send();
    }

    public function lockBracketAction(): Action
    {
        return Action::make('lockBracket')
            ->label('Kunci bagan')
            ->color('success')
            ->authorize(fn (): bool => auth('lts')->user()?->hasPermission('competitions.manage') === true)
            ->requiresConfirmation()
            ->modalHeading('Kunci susunan bagan?')
            ->modalDescription('Setelah dikunci, tim tidak dapat dipindah dan bagan langsung tampil di halaman publik. Jadwal pertandingan bisa diisi setelah ini.')
            ->modalSubmitActionLabel('Ya, kunci bagan')
            ->action(fn () => $this->lock(app(CompetitionBracketService::class), app(CompetitionLifecycleService::class)));
    }

    public function reopenBracketAction(): Action
    {
        return Action::make('reopenBracket')
            ->label('Buka kunci bagan')
            ->color('warning')
            ->authorize(fn (): bool => auth('lts')->user()?->hasPermission('competitions.manage') === true)
            ->requiresConfirmation()
            ->modalHeading('Buka kembali bagan?')
            ->modalDescription('Bagan dibuka kembali agar susunan dapat diubah.')
            ->modalSubmitActionLabel('Ya, buka kembali')
            ->action(fn () => $this->reopen(app(CompetitionBracketService::class)));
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
            ->authorize(
                fn (array $arguments): bool => $this->canManageMatch($this->bracketMatch((string) $arguments['matchId']))
            )
            ->modalWidth('3xl')
            ->modalHeading(
                fn (array $arguments): string => $this->matchHeading($this->bracketMatch((string) $arguments['matchId']))
            )
            ->modalDescription(
                fn (array $arguments): string => $this->matchDescription($this->bracketMatch((string) $arguments['matchId']))
            )
            ->modalSubmitActionLabel(
                fn (array $arguments): string => $this->matchSubmitLabel($this->bracketMatch((string) $arguments['matchId']))
            )
            ->schema(fn (array $arguments): array => $this->matchInputSchema($this->bracketMatch((string) $arguments['matchId'])))
            ->extraModalFooterActions(fn (array $arguments): array => $this->lineupFooterActions($this->bracketMatch((string) $arguments['matchId'])))
            ->fillForm(fn (array $arguments): array => $this->matchInputDefaults($this->bracketMatch((string) $arguments['matchId'])))
            ->action(function (
                array $data,
                array $arguments,
                CompetitionMatchService $matchService,
                MatchEventService $eventService,
                MatchEventScoreProjection $projection,
                MatchResultService $resultService,
            ): void {
                $match = $this->bracketMatch((string) $arguments['matchId']);
                $actor = $this->actor();

                try {
                    if (in_array($match->status, [CompetitionMatchStatus::Draft, CompetitionMatchStatus::Postponed], true)) {
                        $venue = filled($data['venue_id'] ?? null)
                            ? Venue::query()->where('is_active', true)->findOrFail($data['venue_id'])
                            : null;

                        $schedule = $match->status === CompetitionMatchStatus::Draft ? 'schedule' : 'reschedule';
                        $matchService->{$schedule}(
                            $match,
                            TenantTimezone::fromLocal($data['kickoff_date'] . ' ' . $data['kickoff_time']),
                            $venue,
                            isset($data['matchday']) ? (int) $data['matchday'] : null,
                            $actor,
                        );
                        Notification::make()->success()->title('Jadwal pertandingan disimpan')->send();

                        return;
                    }

                    if ($match->status === CompetitionMatchStatus::Scheduled) {
                        $matchService->start($match, $actor);
                        Notification::make()->success()->title('Pertandingan dimulai')->body('Catat gol dan hasil pertandingan di formulir ini.')->send();
                        $this->forceRender();
                        $this->replaceMountedAction('liveMatchInput', ['matchId' => (string) $match->getKey()]);

                        return;
                    }

                    if ($match->status === CompetitionMatchStatus::Live) {
                        DB::transaction(function () use ($data, $match, $actor, $eventService, $matchService, $projection, $resultService): void {
                            $extraTimePlayed = (bool) ($data['extra_time_played'] ?? false);
                            foreach (MatchResultFormSupport::inTimelineOrder($data['events'] ?? []) as $event) {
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
                                    'secondary_competition_roster_id' => filled($event['secondary_competition_roster_id'] ?? null) ? $event['secondary_competition_roster_id'] : null,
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

                        Notification::make()->success()->title('Hasil dikonfirmasi dan pemenang diteruskan ke babak berikutnya')->send();

                        return;
                    }

                    if ($match->status === CompetitionMatchStatus::AwaitingResult) {
                        $resultTimes = $this->matchResultTimes($data, $match);
                        $resultData = [...$data, ...$resultTimes];

                        DB::transaction(function () use ($match, $resultData, $actor, $resultService): void {
                            $resultData = MatchResultFormSupport::recordGoalsAndDeriveScore($match, $resultData, $actor);
                            $draft = $resultService->saveDraft($match->fresh(), $resultData, $actor);
                            $resultService->confirm($draft, $actor);
                        }, 3);

                        Notification::make()->success()->title('Hasil dikonfirmasi dan pemenang diteruskan ke babak berikutnya')->send();
                    }
                } catch (ValidationException $exception) {
                    MatchResultFormSupport::throwWithNotification(
                        $exception,
                        $this->matchFailureTitle($match),
                        ['kickoff_at' => 'kickoff_date'],
                    );
                }
            });
    }

    /** @return list<Component> */
    private function matchInputSchema(CompetitionMatchRecord $match): array
    {
        if (in_array($match->status, [CompetitionMatchStatus::Draft, CompetitionMatchStatus::Postponed], true)) {
            return [
                Grid::make(['default' => 1, 'sm' => 2])->schema([
                    DatePicker::make('kickoff_date')->label('Tanggal pertandingan (WIB)')->native(false)
                        ->displayFormat('d M Y')->format('Y-m-d')->required(),
                    TimePicker::make('kickoff_time')->label('Jam mulai (WIB)')->native(false)->seconds(false)
                        ->format('H:i')->required(),
                ]),
                Select::make('venue_id')->label('Venue')->options(fn (): array => Venue::query()
                    ->where('is_active', true)->orderBy('name')->limit(100)->pluck('name', 'id')->all())
                    ->searchable()->nullable(),
                TextInput::make('matchday')->label('Pekan (opsional)')->numeric()->integer()->minValue(1)->nullable(),
            ];
        }

        if ($match->status === CompetitionMatchStatus::Scheduled) {
            return [
                Placeholder::make('scheduled_start_info')->label('Jadwal pertandingan')->content('Tanggal dan jam jadwal hanya sebagai acuan. Pertandingan bisa dimulai kapan saja setelah bagan dikunci.'),
                $this->lineupReminder($match),
            ];
        }

        if ($match->status === CompetitionMatchStatus::Live) {
            return [
                Toggle::make('extra_time_played')->label('Ada perpanjangan waktu (2 × 15 menit)')->default(false)->live(),
                MatchResultFormSupport::eventsRepeater($match),
                MatchResultFormSupport::liveEventsPreview($match),
                ...$this->penaltyFields($match),
                MatchResultFormSupport::evidenceUpload(),
            ];
        }

        if ($match->status === CompetitionMatchStatus::AwaitingResult) {
            return [
                MatchResultFormSupport::scorePreview($match),
                Toggle::make('extra_time_played')->label('Ada perpanjangan waktu (2 × 15 menit)')->default(false)->live(),
                MatchResultFormSupport::goalsRepeater($match),
                ...$this->penaltyFields($match),
                MatchResultFormSupport::evidenceUpload(),
                Textarea::make('notes')->label('Catatan hasil')->rows(2)->maxLength(5000),
            ];
        }

        return [
            Placeholder::make('match_status')->label('Status pertandingan')->content($match->status->getLabel()),
        ];
    }

    /** @return list<Toggle|TextInput> */
    private function penaltyFields(CompetitionMatchRecord $match): array
    {
        return [
            Toggle::make('penalties_played')->label('Ada adu penalti')->default(false)->live()
                ->visible(fn (Get $get): bool => MatchResultFormSupport::penaltiesApplicable($match, $get, $match->status === CompetitionMatchStatus::Live ? 'events' : 'goals'))
                ->helperText(fn (Get $get): string => MatchResultFormSupport::penaltiesHint($match, $get, $match->status === CompetitionMatchStatus::Live ? 'events' : 'goals'))
                ->afterStateUpdated(function (Get $get, Set $set): void {
                    if (! $get('penalties_played')) {
                        $set('home_penalty_score', null);
                        $set('away_penalty_score', null);
                    }
                }),
            TextInput::make('home_penalty_score')->label('Skor adu penalti kandang')->numeric()->integer()->minValue(0)
                ->required(fn (Get $get): bool => (bool) $get('penalties_played'))
                ->visible(fn (Get $get): bool => (bool) $get('penalties_played') && (MatchResultFormSupport::penaltiesApplicable($match, $get, $match->status === CompetitionMatchStatus::Live ? 'events' : 'goals')))
                ->validationMessages([
                    'required' => 'Skor penalti kandang wajib diisi saat adu penalti aktif.',
                    'numeric' => 'Skor penalti kandang harus berupa angka.',
                    'integer' => 'Skor penalti kandang harus berupa bilangan bulat.',
                    'min' => 'Skor penalti kandang minimal 0.',
                ]),
            TextInput::make('away_penalty_score')->label('Skor adu penalti tandang')->numeric()->integer()->minValue(0)
                ->different('home_penalty_score')
                ->required(fn (Get $get): bool => (bool) $get('penalties_played'))
                ->visible(fn (Get $get): bool => (bool) $get('penalties_played') && (MatchResultFormSupport::penaltiesApplicable($match, $get, $match->status === CompetitionMatchStatus::Live ? 'events' : 'goals')))
                ->validationMessages([
                    'required' => 'Skor penalti tandang wajib diisi saat adu penalti aktif.',
                    'numeric' => 'Skor penalti tandang harus berupa angka.',
                    'integer' => 'Skor penalti tandang harus berupa bilangan bulat.',
                    'min' => 'Skor penalti tandang minimal 0.',
                    'different' => 'Skor penalti tandang tidak boleh sama dengan skor penalti kandang.',
                ]),
        ];
    }

    /** @return array<string, mixed> */
    private function matchInputDefaults(CompetitionMatchRecord $match): array
    {
        if (in_array($match->status, [CompetitionMatchStatus::Draft, CompetitionMatchStatus::Postponed], true)) {
            return [
                'kickoff_date' => TenantTimezone::local($match->kickoff_at)?->toDateString(),
                'kickoff_time' => TenantTimezone::local($match->kickoff_at)?->format('H:i'),
                'venue_id' => $match->venue_id,
                'matchday' => $match->matchday,
            ];
        }

        if ($match->status === CompetitionMatchStatus::Live || $match->status === CompetitionMatchStatus::AwaitingResult) {
            $result = $match->result;

            return [
                'extra_time_played' => $result?->extra_time_played ?? false,
                'penalties_played' => $result?->decision_method?->value === 'penalties',
                'home_penalty_score' => $result?->home_penalty_score,
                'away_penalty_score' => $result?->away_penalty_score,
                'evidence_path' => $result?->evidence_path,
                'notes' => $result?->notes,
            ];
        }

        return [];
    }

    /** @param array<string, mixed> $data
     * @return array{actual_started_at: string, actual_ended_at: string}
     */
    private function matchResultTimes(array $data, CompetitionMatchRecord $match): array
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

    private function bracketMatch(string $matchId): CompetitionMatchRecord
    {
        $bracket = $this->selectedBracket();

        return CompetitionMatchRecord::query()->whereKey($matchId)
            ->whereHas('bracketTie', fn ($query) => $query->where('competition_bracket_id', $bracket->getKey()))
            ->with(['homeEntry.tenant', 'awayEntry.tenant', 'result', 'bracketTie.bracket'])
            ->firstOrFail();
    }

    protected function scheduledMatch(string $matchId): CompetitionMatchRecord
    {
        return $this->bracketMatch($matchId);
    }

    public function canManageMatch(CompetitionMatchRecord $match): bool
    {
        $actor = auth('lts')->user();

        if (! $actor instanceof LtsUser || ! $actor->is_active || ! $actor->hasPermission('competitions.manage')) {
            return false;
        }

        return match ($match->status) {
            CompetitionMatchStatus::Draft, CompetitionMatchStatus::Postponed => $actor->hasPermission('matches.manage')
                && $match->bracketTie?->bracket?->status === CompetitionBracketStatus::Locked,
            CompetitionMatchStatus::Scheduled => $actor->hasPermission('match-events.manage') && $actor->hasPermission('results.manage'),
            CompetitionMatchStatus::Live => $actor->hasPermission('match-events.manage') && $actor->hasPermission('results.manage'),
            CompetitionMatchStatus::AwaitingResult => $actor->hasPermission('results.manage'),
            default => false,
        };
    }

    private function matchHeading(CompetitionMatchRecord $match): string
    {
        return $match->homeEntry?->participantLabel() . ' vs ' . $match->awayEntry?->participantLabel();
    }

    private function matchDescription(CompetitionMatchRecord $match): string
    {
        return match ($match->status) {
            CompetitionMatchStatus::Draft => 'Atur jadwal pertandingan ini.',
            CompetitionMatchStatus::Postponed => 'Pilih jadwal pengganti untuk pertandingan yang ditunda.',
            CompetitionMatchStatus::Scheduled => 'Mulai pertandingan kapan saja. Tanggal dan jam jadwal tidak membatasi waktu mulai.',
            CompetitionMatchStatus::Live => 'Catat gol, kartu, dan pergantian pemain. Waktu selesai dihitung otomatis setelah 90 menit ditambah durasi perpanjangan jika diaktifkan.',
            CompetitionMatchStatus::AwaitingResult => 'Skor dihitung otomatis dari kronologi gol. Lengkapi kronologi yang belum tercatat (gol, kartu, pergantian pemain), lalu konfirmasi; pemenang otomatis masuk ke babak berikutnya.',
            CompetitionMatchStatus::Completed => 'Hasil resmi pertandingan ini sudah tercatat.',
            default => 'Pertandingan ini tidak dapat diubah.',
        };
    }

    private function matchFailureTitle(CompetitionMatchRecord $match): string
    {
        return match ($match->status) {
            CompetitionMatchStatus::Draft, CompetitionMatchStatus::Postponed => 'Jadwal belum bisa disimpan',
            CompetitionMatchStatus::Scheduled => 'Pertandingan belum bisa dimulai',
            default => 'Hasil belum bisa dikonfirmasi',
        };
    }

    private function matchSubmitLabel(CompetitionMatchRecord $match): string
    {
        return match ($match->status) {
            CompetitionMatchStatus::Draft => 'Simpan jadwal',
            CompetitionMatchStatus::Postponed => 'Simpan jadwal baru',
            CompetitionMatchStatus::Scheduled => 'Mulai pertandingan',
            CompetitionMatchStatus::Live, CompetitionMatchStatus::AwaitingResult => 'Konfirmasi hasil',
            default => 'Tutup',
        };
    }

    private function selectedCategory(): CompetitionCategory
    {
        if (blank($this->categoryId)) {
            throw ValidationException::withMessages(['categoryId' => 'Pilih kompetisi dan kelompok usia terlebih dahulu.']);
        }

        return CompetitionCategory::query()->whereKey($this->categoryId)
            ->withBracketFormat()
            ->firstOrFail();
    }

    private function selectedBracket(): CompetitionBracketRecord
    {
        return $this->selectedCategory()->bracket()->firstOrFail();
    }

    private function actor(): LtsUser
    {
        $actor = auth('lts')->user();
        abort_unless($actor instanceof LtsUser && $actor->hasPermission('competitions.manage'), 403);

        return $actor;
    }
}
