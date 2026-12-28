<?php

namespace App\Filament\Lts\Pages;

use App\Enums\CompetitionBracketStatus;
use App\Enums\CompetitionCategoryFormat;
use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionTemplateFormat;
use App\Filament\Concerns\AdvancesCompetitionStatus;
use App\Filament\Concerns\ManagesScheduledMatches;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionGroup;
use App\Models\CompetitionMatch;
use App\Models\CompetitionStanding;
use App\Models\CompetitionStandingOverride;
use App\Models\LtsUser;
use App\Models\Venue;
use App\Services\CompetitionCategoryFinishService;
use App\Services\CompetitionGroupQualificationService;
use App\Services\CompetitionGroupService;
use App\Services\CompetitionLeagueScheduleService;
use App\Services\CompetitionMatchService;
use App\Services\CompetitionPhaseService;
use App\Services\CompetitionStandingOverrideService;
use App\Services\MatchEventScoreProjection;
use App\Services\MatchEventService;
use App\Services\MatchResultService;
use App\Support\CompetitionCategoryStepGuide;
use App\Support\CompetitionDrawGuide;
use App\Support\CompetitionStartReadiness;
use App\Support\MatchResultFormSupport;
use App\Support\TenantTimezone;
use BackedEnum;
use Closure;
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
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use UnitEnum;

class CompetitionLeague extends Page
{
    use AdvancesCompetitionStatus;
    use ManagesScheduledMatches;

    protected static ?string $slug = 'competition-league';

    protected static ?string $navigationLabel = 'Grup & Jadwal';

    protected static ?string $title = 'Grup & Jadwal';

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
            ->withLeaguePageFormat()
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
                ->label('Kompetisi dan kelompok usia')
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
            ->withLeaguePageFormat()
            ->exists(), 404);

        $this->categoryId = $categoryId;
        $this->weekFilter = null;
        $this->teamFilter = null;
        $this->teamFilterData = ['teamFilter' => null];
        $this->form->fill(['categoryId' => $categoryId]);
    }

    public function openStartTaskCategoryId(string $task): ?string
    {
        return in_array($task, [CompetitionStartReadiness::CREATE_GROUPS, CompetitionStartReadiness::CREATE_SCHEDULE], true) ? $this->categoryId : null;
    }

    public function statusCompetition(): ?Competition
    {
        return blank($this->categoryId) ? null : CompetitionCategory::query()->whereKey($this->categoryId)->first()?->competition;
    }

    public function getViewData(): array
    {
        $categories = CompetitionCategory::query()
            ->withLeaguePageFormat()
            ->with(['competition', 'ageGroup', 'competitionTemplate', 'phaseTemplate'])
            ->withCount([
                'entries as approved_entries_count' => fn (Builder $query): Builder => $query->approved(),
                'matches as matches_count' => fn (Builder $query): Builder => $query->whereNull('competition_bracket_tie_id'),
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
            $unassignedMatches = $category->matches()->whereNull('competition_bracket_tie_id')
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
        $matchCount = $category?->matches()->whereNull('competition_bracket_tie_id')->count() ?? 0;
        $scheduleTemplate = $category?->scheduleTemplate();
        $templateFormat = $scheduleTemplate?->format;
        $hasLeagueTemplate = in_array($templateFormat, [CompetitionTemplateFormat::LeagueSingleRound, CompetitionTemplateFormat::LeagueHomeAway], true)
            && $scheduleTemplate?->is_active;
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

        $finishService = app(CompetitionCategoryFinishService::class);
        $isGroupStage = $category?->format() === CompetitionCategoryFormat::GroupKnockout;
        $qualification = app(CompetitionGroupQualificationService::class);
        $showGroupRules = $isGroupStage && $groups->isNotEmpty() && ! $category->isFirstPhaseClosed();
        $scheduleBlocker = match (true) {
            $category === null || $matchCount > 0 => null,
            ! $hasLeagueTemplate => 'Pilih format pertandingan untuk kelompok usia ini dulu di halaman kompetisi.',
            $approvedCount < 2 => 'Jadwal baru bisa dibuat setelah minimal 2 tim disetujui.',
            $isGroupStage && $groups->isEmpty() => 'Buat grup dulu sebelum membuat jadwal fase grup.',
            $unassignedApprovedEntries->isNotEmpty() => 'Masih ada ' . $unassignedApprovedEntries->count() . ' tim yang belum masuk grup. Pindahkan ke salah satu grup dulu.',
            $groups->contains(fn ($group): bool => $group->groupEntries->where('entry.status', CompetitionEntryStatus::Approved)->count() < 2) => 'Setiap grup harus memiliki minimal 2 tim disetujui.',
            default => null,
        };

        return [
            'scheduleBlocker' => $scheduleBlocker,
            'quotaSummary' => $isGroupStage && $groups->isNotEmpty() ? $qualification->quotaSplit($category)->describe() : null,
            'structureWarning' => $showGroupRules ? $qualification->structureBlocker($category) : null,
            'guideSteps' => $category === null ? [] : app(CompetitionCategoryStepGuide::class)->steps($category),
            'guidePageUrl' => static::getUrl(panel: 'lts'),
            'finishBlocker' => match (true) {
                $category === null || $category->isFinished() => null,
                $category->format()?->hasTwoPhases() === true => $category->isFirstPhaseClosed() ? null : app(CompetitionPhaseService::class)->closeBlocker($category),
                default => $finishService->leagueFinishBlocker($category),
            },
            'isTwoPhase' => $category?->format()?->hasTwoPhases() === true,
            'firstPhaseName' => $category?->format()?->firstPhaseName() ?? 'liga',
            'secondPhaseName' => $category?->format()?->secondPhaseName() ?? 'playoff',
            'scheduleFormatLabel' => $scheduleTemplate?->format?->getLabel(),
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
            ->withLeaguePageFormat()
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
            ->withLeaguePageFormat()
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
            ->label('Buat jadwal otomatis')
            ->icon('heroicon-o-sparkles')
            ->authorize(fn (): bool => auth('lts')->user()?->hasPermission('matches.manage') === true)
            ->requiresConfirmation()
            ->modalHeading(fn (): string => $this->isGroupStageSelected() ? 'Buat jadwal fase grup?' : 'Buat jadwal Liga?')
            ->modalDescription(function (array $arguments): string {
                $scheduleName = $this->isGroupStageSelected() ? 'fase grup' : 'Liga';

                return ($arguments['scope'] ?? null) === 'groups'
                    ? "Buat jadwal {$scheduleName} untuk semua grup sesuai susunan saat ini? Susunan grup dan jadwal tidak dapat dibuat ulang setelah dibuat."
                    : "Buat jadwal {$scheduleName} untuk semua tim yang sudah disetujui? Jadwal yang dibuat tidak dapat dibuat ulang.";
            })
            ->modalSubmitActionLabel('Ya, buat jadwal')
            ->action(fn () => $this->generateSchedule(app(CompetitionLeagueScheduleService::class)));
    }

    public function finishLeagueAction(): Action
    {
        return Action::make('finishLeague')
            ->label('Tutup liga & tetapkan juara')
            ->icon('heroicon-o-trophy')
            ->color('success')
            ->authorize(fn (): bool => auth('lts')->user()?->hasPermission('competitions.manage') === true)
            ->visible(fn (): bool => $this->leagueCategoryForFinish()?->isFinished() === false
                && $this->leagueCategoryForFinish()?->format() === CompetitionCategoryFormat::League
                && $this->leagueCategoryForFinish()?->groups()->doesntExist() === true)
            ->disabled(fn (): bool => $this->finishBlocker() !== null)
            ->tooltip(fn (): ?string => $this->finishBlocker())
            ->requiresConfirmation()
            ->modalIcon('heroicon-o-trophy')
            ->modalHeading('Tetapkan juara?')
            ->modalDescription(fn (): string => $this->podiumPreview())
            ->modalSubmitActionLabel('Ya, tetapkan juara')
            ->action(function (): void {
                try {
                    $category = app(CompetitionCategoryFinishService::class)->finishLeague($this->selectedCategory(), $this->actor());
                    Notification::make()->success()->title('Juara ditetapkan')
                        ->body('Juara: ' . ($category->champion?->participantLabel() ?? '—') . '. Podium tampil di halaman publik.')
                        ->send();
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('Liga belum bisa ditutup')
                        ->body(collect($exception->errors())->flatten()->implode(' '))->send();
                }
            });
    }

    public function finishLeagueManuallyAction(): Action
    {
        return Action::make('finishLeagueManually')
            ->label('Tetapkan juara manual')
            ->icon('heroicon-o-trophy')
            ->color('success')
            ->authorize(fn (): bool => auth('lts')->user()?->hasPermission('competitions.manage') === true)
            ->visible(fn (): bool => $this->leagueCategoryForFinish()?->isFinished() === false
                && $this->leagueCategoryForFinish()?->format() === CompetitionCategoryFormat::League
                && $this->leagueCategoryForFinish()?->groups()->exists() === true)
            ->disabled(fn (): bool => $this->finishBlocker() !== null)
            ->tooltip(fn (): ?string => $this->finishBlocker())
            ->modalHeading('Tetapkan juara')
            ->modalDescription('Liga ini memakai grup, jadi juara dipilih sendiri oleh penyelenggara. Podium tampil di halaman publik.')
            ->modalSubmitActionLabel('Tetapkan juara')
            ->schema([
                Select::make('champion_entry_id')->label('Juara')->options(fn (): array => $this->approvedEntryOptions())->required(),
                Select::make('runner_up_entry_id')->label('Runner-up')->options(fn (): array => $this->approvedEntryOptions())->required(),
                Select::make('third_place_entry_id')->label('Juara 3')->options(fn (): array => $this->approvedEntryOptions()),
            ])
            ->action(function (array $data): void {
                try {
                    $category = app(CompetitionCategoryFinishService::class)->finishLeagueManually(
                        $this->selectedCategory(),
                        $this->actor(),
                        (string) $data['champion_entry_id'],
                        (string) $data['runner_up_entry_id'],
                        filled($data['third_place_entry_id'] ?? null) ? (string) $data['third_place_entry_id'] : null,
                    );
                    Notification::make()->success()->title('Juara ditetapkan')
                        ->body('Juara: ' . ($category->champion?->participantLabel() ?? '—') . '. Podium tampil di halaman publik.')
                        ->send();
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('Juara belum bisa ditetapkan')
                        ->body(collect($exception->errors())->flatten()->implode(' '))->send();
                }
            });
    }

    /** @return array<string, string> */
    private function approvedEntryOptions(): array
    {
        $category = $this->leagueCategoryForFinish();

        if ($category === null) {
            return [];
        }

        return $category->entries()->approved()->with(['tenant', 'tournamentTeam'])->orderBy('display_name')->get()
            ->mapWithKeys(fn (CompetitionEntry $entry): array => [(string) $entry->getKey() => $entry->participantLabel()])
            ->all();
    }

    public function reopenLeagueAction(): Action
    {
        return Action::make('reopenLeague')
            ->label('Buka kembali liga')
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('warning')
            ->authorize(fn (): bool => auth('lts')->user()?->hasPermission('competitions.manage') === true)
            ->visible(fn (): bool => $this->leagueCategoryForFinish()?->isFinished() === true
                && $this->leagueCategoryForFinish()?->format() === CompetitionCategoryFormat::League
                && $this->leagueCategoryForFinish()?->competition->status !== CompetitionStatus::Completed)
            ->requiresConfirmation()
            ->modalHeading('Buka kembali liga?')
            ->modalDescription('Juara yang sudah ditetapkan akan dihapus. Tutup liga lagi setelah koreksi selesai.')
            ->modalSubmitActionLabel('Ya, buka kembali')
            ->action(function (): void {
                try {
                    app(CompetitionCategoryFinishService::class)->reopenLeague($this->selectedCategory(), $this->actor());
                    Notification::make()->warning()->title('Liga dibuka kembali')->send();
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('Liga tidak dapat dibuka kembali')
                        ->body(collect($exception->errors())->flatten()->implode(' '))->send();
                }
            });
    }

    public function closePhaseAction(): Action
    {
        return Action::make('closePhase')
            ->label(fn (): string => 'Tutup fase ' . $this->firstPhaseName())
            ->icon('heroicon-o-flag')
            ->color('success')
            ->authorize(fn (): bool => auth('lts')->user()?->hasPermission('competitions.manage') === true)
            ->visible(fn (): bool => $this->twoPhaseCategory()?->isFirstPhaseClosed() === false)
            ->disabled(fn (): bool => $this->phaseCloseBlocker() !== null)
            ->tooltip(fn (): ?string => $this->phaseCloseBlocker())
            ->requiresConfirmation()
            ->modalIcon('heroicon-o-flag')
            ->modalHeading(fn (): string => 'Tutup fase ' . $this->firstPhaseName() . '?')
            ->modalDescription(fn (): string => $this->closePhaseSummary())
            ->modalContent(fn (): ?View => $this->closePhasePreview())
            ->modalWidth(Width::Large)
            ->modalSubmitActionLabel(fn (): string => 'Ya, tutup fase ' . $this->firstPhaseName())
            ->action(function (): void {
                try {
                    $name = $this->firstPhaseName();
                    app(CompetitionPhaseService::class)->closePhase($this->selectedCategory(), $this->actor());
                    Notification::make()->success()->title("Fase {$name} ditutup")
                        ->body("Bagan {$this->secondPhaseName()} sudah dibuat sebagai draf. Periksa susunannya di menu Bagan Knockout, lalu kunci.")
                        ->send();
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('Fase ' . $this->firstPhaseName() . ' belum bisa ditutup')
                        ->body(collect($exception->errors())->flatten()->implode(' '))->send();
                }
            });
    }

    public function reopenPhaseAction(): Action
    {
        return Action::make('reopenPhase')
            ->label(fn (): string => 'Buka kembali fase ' . $this->firstPhaseName())
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('warning')
            ->authorize(fn (): bool => auth('lts')->user()?->hasPermission('competitions.manage') === true)
            ->visible(fn (): bool => $this->twoPhaseCategory()?->isFirstPhaseClosed() === true
                && $this->twoPhaseCategory()?->competition->status !== CompetitionStatus::Completed)
            ->disabled(fn (): bool => $this->reopenPhaseBlocker() !== null)
            ->tooltip(fn (): ?string => $this->reopenPhaseBlocker())
            ->requiresConfirmation()
            ->modalHeading(fn (): string => 'Buka kembali fase ' . $this->firstPhaseName() . '?')
            ->modalDescription(fn (): string => "Bagan {$this->secondPhaseName()} draf akan dihapus dan hasil {$this->firstPhaseName()} bisa dikoreksi lagi. Tutup fase {$this->firstPhaseName()} lagi setelah koreksi selesai.")
            ->modalSubmitActionLabel('Ya, buka kembali')
            ->action(function (): void {
                try {
                    app(CompetitionPhaseService::class)->reopenPhase($this->selectedCategory(), $this->actor());
                    Notification::make()->warning()->title('Fase ' . $this->firstPhaseName() . ' dibuka kembali')->send();
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('Fase ' . $this->firstPhaseName() . ' tidak dapat dibuka kembali')
                        ->body(collect($exception->errors())->flatten()->implode(' '))->send();
                }
            });
    }

    private function isGroupStageSelected(): bool
    {
        return $this->leagueCategoryForFinish()?->format() === CompetitionCategoryFormat::GroupKnockout;
    }

    private function reopenPhaseBlocker(): ?string
    {
        $category = $this->twoPhaseCategory();

        if ($category === null || ! $category->bracket()->where('status', CompetitionBracketStatus::Locked->value)->exists()) {
            return null;
        }

        return "Bagan {$this->secondPhaseName()} sudah dikunci. Buka kunci bagan di menu Bagan Knockout dulu.";
    }

    private function twoPhaseCategory(): ?CompetitionCategory
    {
        $category = $this->leagueCategoryForFinish();

        return $category?->format()?->hasTwoPhases() === true ? $category : null;
    }

    private function firstPhaseName(): string
    {
        return $this->twoPhaseCategory()?->format()?->firstPhaseName() ?? 'liga';
    }

    private function secondPhaseName(): string
    {
        return $this->twoPhaseCategory()?->format()?->secondPhaseName() ?? 'playoff';
    }

    public function viewStandingsAction(): Action
    {
        return Action::make('viewStandings')
            ->label('Lihat klasemen')
            ->icon(Heroicon::OutlinedTrophy)
            ->color('gray')
            ->visible(fn (): bool => $this->categoryId !== null && CompetitionStandings::canAccess())
            ->url(fn (): string => $this->standingsUrl());
    }

    /** Klasemen filtered to the age group on this page, opened on the group that needs a draw when there is one. */
    private function standingsUrl(): string
    {
        $category = $this->selectedCategory();

        return CompetitionStandings::getUrl(['filter' => array_filter([
            'competition_id' => (string) $category->competition_id,
            'competition_category_id' => (string) $category->getKey(),
            'competition_group_id' => $this->blockingGroupTie()['group']->id ?? null,
        ])], panel: 'lts');
    }

    public function decideGroupTieAction(): Action
    {
        return $this->drawOrderAction(
            'decideGroupTie',
            fn (): Collection => $this->groupTiedEntries(),
            function (array $orderedEntryIds): void {
                $tie = $this->blockingGroupTie();

                if ($tie === null) {
                    throw ValidationException::withMessages(['order' => 'Tidak ada tim yang perlu diputuskan urutannya.']);
                }

                app(CompetitionStandingOverrideService::class)->decide($tie['row'], $orderedEntryIds, $this->actor());
            },
            heading: fn (): string => CompetitionDrawGuide::drawHeading($this->groupTiedRows()),
            description: fn (): string => CompetitionDrawGuide::drawDescription($this->groupTiedRows()),
            fieldLabel: fn (int $index): string => 'Peringkat ' . ($this->groupTiedRows()->min('rank') + $index),
        )->label(fn (): string => 'Putuskan urutan ' . ($this->blockingGroupTie()['group']->name ?? 'grup'));
    }

    public function decideBestRankedAction(): Action
    {
        return $this->drawOrderAction(
            'decideBestRanked',
            fn (): Collection => $this->bestRankedTiedEntries(),
            fn (array $orderedEntryIds) => app(CompetitionGroupQualificationService::class)->decideBestRanked($this->selectedCategory(), $orderedEntryIds, $this->actor()),
            heading: fn (): string => 'Urutkan peringkat ' . $this->bestRankedPosition() . ' terbaik antar grup',
            description: fn (): string => 'Kamu sedang mengurutkan peringkat ' . $this->bestRankedPosition() . ' dari grup yang berbeda: '
                . $this->bestRankedTiedEntries()->pluck('display_name')->join(', ', ' dan ')
                . '. Nilainya sama persis, jadi yang diurutkan lebih atas yang lebih dulu dapat jatah lolos. Undi dulu, lalu isi sesuai hasilnya.',
            fieldLabel: fn (int $index): string => 'Urutan ' . ($index + 1) . ($index === 0 ? ' (pemenang undian)' : ''),
        )->label(fn (): string => 'Putuskan urutan peringkat ' . $this->bestRankedPosition() . ' terbaik');
    }

    /**
     * A button that records the order drawn for the given level teams, shown only while there are some.
     *
     * @param  Closure(): Collection<int, CompetitionEntry>  $tiedEntries
     * @param  Closure(list<string>): mixed  $save
     * @param  Closure(): string  $heading
     * @param  Closure(): string  $description
     * @param  Closure(int): string  $fieldLabel
     */
    private function drawOrderAction(string $name, Closure $tiedEntries, Closure $save, Closure $heading, Closure $description, Closure $fieldLabel): Action
    {
        return Action::make($name)
            ->icon('heroicon-o-arrows-up-down')
            ->color('warning')
            ->authorize(fn (): bool => auth('lts')->user()?->hasPermission('competitions.manage') === true)
            ->visible(fn (): bool => $tiedEntries()->isNotEmpty())
            ->modalHeading($heading)
            ->modalDescription($description)
            ->modalSubmitActionLabel('Simpan urutan')
            ->fillForm(fn (): array => $tiedEntries()->values()
                ->mapWithKeys(fn (CompetitionEntry $entry, int $index): array => ['position_' . ($index + 1) => (string) $entry->getKey()])
                ->all())
            ->schema(fn (): array => $tiedEntries()->values()
                ->map(fn (CompetitionEntry $entry, int $index): Select => Select::make('position_' . ($index + 1))
                    ->label($fieldLabel($index))
                    ->options($tiedEntries()->mapWithKeys(fn (CompetitionEntry $tied): array => [(string) $tied->getKey() => $tied->participantLabel()])->all())
                    ->required())
                ->all())
            ->action(function (array $data) use ($save): void {
                $orderedEntryIds = collect($data)->sortKeys()->values()->map(fn (mixed $id): string => (string) $id)->all();

                try {
                    $save($orderedEntryIds);
                    Notification::make()->success()->title('Urutan diputuskan')->send();
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('Urutan belum bisa disimpan')
                        ->body(collect($exception->errors())->flatten()->implode(' '))->send();
                }
            });
    }

    public function clearBestRankedDecisionAction(): Action
    {
        return Action::make('clearBestRankedDecision')
            ->label(fn (): string => 'Batalkan urutan peringkat ' . $this->bestRankedPosition() . ' terbaik')
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('danger')
            ->authorize(fn (): bool => auth('lts')->user()?->hasPermission('competitions.manage') === true)
            ->visible(fn (): bool => $this->hasBestRankedDecision())
            ->requiresConfirmation()
            ->modalHeading('Batalkan keputusan urutan?')
            ->modalDescription('Urutan peringkat terbaik kembali mengikuti perhitungan otomatis. Kalau masih ada tim yang sama persis, urutannya harus diputuskan lagi.')
            ->action(function (): void {
                try {
                    app(CompetitionGroupQualificationService::class)->clearBestRankedDecision($this->selectedCategory(), $this->actor());
                    Notification::make()->success()->title('Keputusan urutan dibatalkan')->send();
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('Keputusan urutan belum bisa dibatalkan')
                        ->body(collect($exception->errors())->flatten()->implode(' '))->send();
                }
            });
    }

    private function groupStageCategory(): ?CompetitionCategory
    {
        $category = $this->leagueCategoryForFinish();

        return $category !== null && $category->format() === CompetitionCategoryFormat::GroupKnockout && ! $category->isFirstPhaseClosed() ? $category : null;
    }

    private function bestRankedPosition(): int
    {
        $category = $this->groupStageCategory();

        return $category === null ? 0 : app(CompetitionGroupQualificationService::class)->quotaSplit($category)->perGroup + 1;
    }

    /** @return array{group: CompetitionGroup, row: CompetitionStanding}|null */
    private function blockingGroupTie(): ?array
    {
        $category = $this->groupStageCategory();

        if ($category === null || $category->competition->status !== CompetitionStatus::Active
            || app(CompetitionStandingOverrideService::class)->awaitsResults($category)) {
            return null;
        }

        return app(CompetitionGroupQualificationService::class)->blockingGroupTie($category);
    }

    /** @return Collection<int, CompetitionStanding> */
    private function groupTiedRows(): Collection
    {
        $tie = $this->blockingGroupTie();

        return $tie === null ? collect() : app(CompetitionStandingOverrideService::class)->tiedGroupRows($tie['row'])->toBase();
    }

    /** @return Collection<int, CompetitionEntry> */
    private function groupTiedEntries(): Collection
    {
        return $this->groupTiedRows()->map(fn (CompetitionStanding $row): CompetitionEntry => $row->entry);
    }

    /** @return Collection<int, CompetitionEntry> */
    private function bestRankedTiedEntries(): Collection
    {
        $category = $this->groupStageCategory();

        if ($category === null || $category->competition->status !== CompetitionStatus::Active
            || app(CompetitionStandingOverrideService::class)->awaitsResults($category)) {
            return collect();
        }

        return app(CompetitionGroupQualificationService::class)->tiedAtBestRankedLine($category);
    }

    private function hasBestRankedDecision(): bool
    {
        $category = $this->groupStageCategory();

        return $category !== null
            && $category->competition->status === CompetitionStatus::Active
            && CompetitionStandingOverride::query()->where('competition_category_id', $category->getKey())->whereNull('competition_group_id')->exists();
    }

    private function phaseCloseBlocker(): ?string
    {
        $category = $this->twoPhaseCategory();

        return $category === null ? null : app(CompetitionPhaseService::class)->closeBlocker($category);
    }

    private function closePhaseSummary(): string
    {
        $category = $this->twoPhaseCategory();

        if ($category === null) {
            return '';
        }

        return 'Tim yang lolos ke ' . ($category->format() === CompetitionCategoryFormat::GroupKnockout ? 'knockout' : 'playoff') . ', diurutkan sesuai unggulan.';
    }

    private function closePhasePreview(): ?View
    {
        $category = $this->twoPhaseCategory();

        if ($category === null) {
            return null;
        }

        return view('filament.lts.components.close-phase-preview', [
            'category' => $category,
            'qualifiers' => app(CompetitionPhaseService::class)->qualifiers($category),
        ]);
    }

    private function leagueCategoryForFinish(): ?CompetitionCategory
    {
        if ($this->categoryId === null) {
            return null;
        }

        return CompetitionCategory::query()
            ->whereKey($this->categoryId)
            ->withLeaguePageFormat()
            ->with('competition')
            ->first();
    }

    private function finishBlocker(): ?string
    {
        $category = $this->leagueCategoryForFinish();

        if ($category === null) {
            return null;
        }

        $service = app(CompetitionCategoryFinishService::class);

        return $category->groups()->exists() ? $service->manualFinishBlocker($category) : $service->leagueFinishBlocker($category);
    }

    private function podiumPreview(): string
    {
        $category = $this->leagueCategoryForFinish();

        if ($category === null) {
            return '';
        }

        $labels = ['Juara', 'Runner-up', 'Juara 3'];
        $podium = $category->standings()->whereNull('competition_group_id')->where('rank', '<=', 3)
            ->with('entry.tenant', 'entry.tournamentTeam')->orderBy('rank')->get()
            ->map(fn ($standing, int $index): string => $labels[$index] . ': ' . $standing->entry->participantLabel());

        return 'Sesuai klasemen akhir — ' . $podium->implode(' · ') . '. Podium akan tampil di halaman publik.';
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
            ->label('Buat grup otomatis')
            ->authorize(fn (): bool => $this->actor()->hasPermission('competitions.manage'))
            ->modalWidth('md')
            ->modalHeading('Buat grup otomatis')
            ->modalDescription('Pilih jumlah grup. Sistem akan membuat grup dan membagikan seluruh tim yang disetujui secara otomatis.')
            ->modalSubmitActionLabel('Buat grup')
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
            ->extraModalFooterActions(fn (array $arguments): array => $this->lineupFooterActions($this->leagueMatch((string) $arguments['matchId'])))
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
                            $match->hasFixedMatchday() || ! isset($data['matchday']) ? $match->matchday : (int) $data['matchday'],
                            $actor,
                        );

                        Notification::make()->success()->title('Jadwal pertandingan disimpan')->send();

                        return;
                    }

                    if ($match->status === CompetitionMatchStatus::Scheduled) {
                        $matchService->start($match, $actor);
                        Notification::make()->success()->title('Pertandingan dimulai')->body('Catat gol, kartu, dan pergantian pemain di formulir ini.')->send();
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

                        Notification::make()->success()->title('Hasil pertandingan dikonfirmasi')->send();

                        return;
                    }

                    if ($match->status === CompetitionMatchStatus::AwaitingResult) {
                        $resultTimes = $this->matchResultTimes($data, $match);
                        $draft = $resultService->saveDraft($match, [...$data, ...$resultTimes], $actor);
                        $resultService->confirm($draft, $actor);
                        Notification::make()->success()->title('Hasil pertandingan dikonfirmasi')->send();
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

    private function matchFailureTitle(CompetitionMatch $match): string
    {
        return match ($match->status) {
            CompetitionMatchStatus::Draft, CompetitionMatchStatus::Postponed => 'Jadwal belum bisa disimpan',
            CompetitionMatchStatus::Scheduled => 'Pertandingan belum bisa dimulai',
            default => 'Hasil belum bisa dikonfirmasi',
        };
    }

    protected function scheduledMatch(string $matchId): CompetitionMatch
    {
        return $this->leagueMatch($matchId);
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
                    DatePicker::make('kickoff_date')->label('Tanggal pertandingan (WIB)')->native(false)
                        ->displayFormat('d M Y')->format('Y-m-d')->required(),
                    TimePicker::make('kickoff_time')->label('Jam mulai (WIB)')->native(false)->seconds(false)
                        ->format('H:i')->required(),
                ]),
                Select::make('venue_id')->label('Venue')->options(fn (): array => Venue::query()
                    ->where('is_active', true)->orderBy('name')->limit(100)->pluck('name', 'id')->all())
                    ->searchable()->nullable(),
                TextInput::make('matchday')->label('Pekan')->numeric()->integer()->minValue(1)->nullable()
                    ->disabled($match->hasFixedMatchday())
                    ->helperText($match->hasFixedMatchday() ? 'Mengikuti jadwal yang sudah dibuat.' : null),
            ];
        }

        if ($match->status === CompetitionMatchStatus::Scheduled) {
            return [
                Placeholder::make('scheduled_start_info')->label('Jadwal pertandingan')
                    ->content('Tanggal dan jam jadwal hanya sebagai acuan. Pertandingan bisa dimulai kapan saja.'),
                $this->lineupReminder($match),
            ];
        }

        if ($match->status === CompetitionMatchStatus::Live) {
            return [
                Toggle::make('extra_time_played')->label('Ada perpanjangan waktu (2 × 15 menit)')->default(false)->live(),
                MatchResultFormSupport::eventsRepeater($match),
                MatchResultFormSupport::liveEventsPreview($match),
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
                MatchResultFormSupport::evidenceUpload(),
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
                MatchResultFormSupport::evidenceUpload(),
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
                'kickoff_date' => TenantTimezone::local($match->kickoff_at)?->toDateString(),
                'kickoff_time' => TenantTimezone::local($match->kickoff_at)?->format('H:i'),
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
            CompetitionMatchStatus::Live => 'Catat gol, kartu, dan pergantian pemain. Waktu selesai dihitung otomatis dari durasi pertandingan.',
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

    private function selectedCategory(): CompetitionCategory
    {
        return CompetitionCategory::query()
            ->whereKey($this->categoryId)
            ->withLeaguePageFormat()
            ->with(['competition', 'competitionTemplate', 'phaseTemplate'])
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
