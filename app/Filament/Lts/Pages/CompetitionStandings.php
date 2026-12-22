<?php

namespace App\Filament\Lts\Pages;

use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Filament\Concerns\AdvancesCompetitionStatus;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionGroup;
use App\Models\CompetitionStanding;
use App\Models\LtsUser;
use App\Services\CompetitionStandingOverrideService;
use App\Support\CompetitionDrawGuide;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * @property-read Schema $form
 */
class CompetitionStandings extends Page implements HasTable
{
    use AdvancesCompetitionStatus;
    use InteractsWithTable;

    protected static ?string $slug = 'standings';

    protected static ?string $navigationLabel = 'Klasemen';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedTrophy;

    protected static string | UnitEnum | null $navigationGroup = 'Kompetisi';

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'Klasemen';

    protected string $view = 'filament.lts.pages.competition-standings-page';

    /** @var array<string, mixed>|null */
    #[Url(as: 'filter')]
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof LtsUser && $user->is_active && $user->hasPermission('statistics.view');
    }

    public function statusCompetition(): ?Competition
    {
        $competitionId = $this->data['competition_id'] ?? null;

        return blank($competitionId) ? null : Competition::query()
            ->where('type', '!=', CompetitionType::Friendly->value)
            ->whereKey($competitionId)
            ->first();
    }

    public function mount(): void
    {
        $this->data = $this->validatedFilterState($this->data ?? []);
        $this->form->fill($this->data);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('competition_id')->label('Kompetisi')->searchable()->live()
                ->placeholder('Pilih kompetisi')
                ->options(fn (): array => Competition::query()
                    ->where('type', '!=', CompetitionType::Friendly->value)
                    ->orderByDesc('created_at')->orderByDesc('id')->limit(5)->pluck('name', 'id')->all())
                ->getSearchResultsUsing(fn (string $search): array => Competition::query()
                    ->where('type', '!=', CompetitionType::Friendly->value)
                    ->whereRaw('LOWER(name) LIKE ?', ['%' . Str::lower($search) . '%'])
                    ->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                ->getOptionLabelUsing(fn ($value): ?string => Competition::query()->where('type', '!=', CompetitionType::Friendly->value)->whereKey($value)->value('name'))
                ->afterStateUpdated(function (Set $set, ?string $state): void {
                    $categoryId = filled($state) ? $this->firstCategoryId($state) : null;
                    $set('competition_category_id', $categoryId);
                    $set('competition_group_id', $this->firstGroupId($categoryId));
                })
                ->required(),
            Select::make('competition_category_id')->label('Kelompok usia')->searchable()->live()
                ->placeholder('Pilih kelompok usia')
                ->disabled(fn (Get $get): bool => blank($get('competition_id')))
                ->options(fn (Get $get): array => filled($get('competition_id'))
                    ? CompetitionCategory::query()
                        ->where('competition_id', $get('competition_id'))
                        ->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all()
                    : [])
                ->getSearchResultsUsing(fn (Get $get, string $search): array => CompetitionCategory::query()
                    ->where('competition_id', $get('competition_id'))
                    ->whereRaw('LOWER(name) LIKE ?', ['%' . Str::lower($search) . '%'])
                    ->orderBy('sort_order')->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                ->getOptionLabelUsing(fn (Get $get, $value): ?string => CompetitionCategory::query()
                    ->where('competition_id', $get('competition_id'))->whereKey($value)->value('name'))
                ->afterStateUpdated(fn (Set $set, ?string $state): mixed => $set('competition_group_id', $this->firstGroupId($state)))
                ->required(),
            Select::make('competition_group_id')->label('Grup')->searchable()->live()
                ->placeholder('Pilih grup')
                ->visible(fn (Get $get): bool => filled($get('competition_category_id'))
                    && CompetitionCategory::query()->whereKey($get('competition_category_id'))->whereHas('groups')->exists())
                ->disabled(fn (Get $get): bool => blank($get('competition_category_id')))
                ->options(fn (Get $get): array => filled($get('competition_category_id'))
                    ? CompetitionGroup::query()
                        ->where('competition_category_id', $get('competition_category_id'))
                        ->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all()
                    : [])
                ->getSearchResultsUsing(fn (Get $get, string $search): array => CompetitionGroup::query()
                    ->where('competition_category_id', $get('competition_category_id'))
                    ->whereRaw('LOWER(name) LIKE ?', ['%' . Str::lower($search) . '%'])
                    ->orderBy('sort_order')->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                ->getOptionLabelUsing(fn (Get $get, $value): ?string => CompetitionGroup::query()
                    ->where('competition_category_id', $get('competition_category_id'))->whereKey($value)->value('name'))
                ->required(fn (Get $get): bool => filled($get('competition_category_id'))
                    && CompetitionCategory::query()->whereKey($get('competition_category_id'))->whereHas('groups')->exists()),
        ])->columns(['default' => 1, 'md' => 3])->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([View::make('filament.lts.pages.competition-standings')->columnSpanFull()]);
    }

    public function table(Table $table): Table
    {
        return $table->query(fn (): Builder => $this->standingsQuery())
            ->columns([
                TextColumn::make('rank')->label('Pos')->sortable()->alignCenter()->badge()
                    ->color(fn (CompetitionStanding $record): string => $record->rank === 1 && $record->played > 0 ? 'warning' : 'gray'),
                ImageColumn::make('entry.tenant.logo_path')->label('')->disk('public')->circular()->imageSize(32)->grow(false),
                TextColumn::make('entry.participant_label')->label('Tim - SSB')->weight(FontWeight::Medium)
                    ->state(fn (CompetitionStanding $record): string => $record->entry->participantLabel())->wrap(),
                TextColumn::make('played')->label('P')->alignCenter()->tooltip('Main'),
                TextColumn::make('wins')->label('M')->alignCenter()->tooltip('Menang'),
                TextColumn::make('draws')->label('S')->alignCenter()->tooltip('Seri'),
                TextColumn::make('losses')->label('K')->alignCenter()->tooltip('Kalah'),
                TextColumn::make('goals_for')->label('GM')->alignCenter()->tooltip('Gol memasukkan'),
                TextColumn::make('goals_against')->label('GK')->alignCenter()->tooltip('Gol kemasukan'),
                TextColumn::make('goal_difference')->label('SG')->sortable()->alignCenter()->tooltip('Selisih gol')
                    ->formatStateUsing(fn (int $state): string => ($state > 0 ? '+' : '') . $state)
                    ->color(fn (int $state): string => match (true) {
                        $state > 0 => 'success',
                        $state < 0 => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('points')->label('Poin')->sortable()->alignCenter()->badge()->color('primary')->weight(FontWeight::Bold),
                TextColumn::make('is_tied')->label('Keterangan')->badge()
                    ->state(fn (CompetitionStanding $record): ?string => match (true) {
                        $record->is_tied => $this->tableAwaitsResults ? null : 'Masih seri',
                        $record->decided_by_draw => 'Diundi',
                        default => null,
                    })
                    ->color(fn (CompetitionStanding $record): string => $record->decided_by_draw ? 'info' : 'warning')
                    ->placeholder('—'),
            ])
            ->recordActions([
                $this->decideTieAction(),
                $this->clearTieDecisionAction(),
            ])
            ->defaultSort('rank')
            ->striped()
            ->paginated(false)
            ->emptyStateHeading(fn (): string => $this->emptyStateHeading())
            ->emptyStateDescription('Klasemen dihitung otomatis dari hasil resmi pertandingan yang sudah dikonfirmasi.');
    }

    private function decideTieAction(): Action
    {
        return Action::make('decideTie')
            ->label('Putuskan urutan')
            ->icon(Heroicon::OutlinedScale)
            ->color('warning')
            ->visible(fn (CompetitionStanding $record): bool => $record->is_tied && ! $this->tableAwaitsResults && $this->canDecideTie($record))
            ->modalHeading(fn (CompetitionStanding $record): string => CompetitionDrawGuide::drawHeading($this->tiedRows($record)))
            ->modalDescription(fn (CompetitionStanding $record): string => CompetitionDrawGuide::drawDescription($this->tiedRows($record)))
            ->modalSubmitActionLabel('Simpan urutan')
            ->fillForm(fn (CompetitionStanding $record): array => $this->tiedRows($record)
                ->values()
                ->mapWithKeys(fn (CompetitionStanding $row, int $index): array => ['position_' . ($index + 1) => (string) $row->competition_entry_id])
                ->all())
            ->schema(fn (CompetitionStanding $record): array => $this->tiedRows($record)
                ->values()
                ->map(fn (CompetitionStanding $row, int $index): Select => Select::make('position_' . ($index + 1))
                    ->label('Peringkat ' . ($this->tiedRows($record)->min('rank') + $index))
                    ->options($this->tiedRows($record)->mapWithKeys(fn (CompetitionStanding $tied): array => [
                        (string) $tied->competition_entry_id => $tied->entry->participantLabel(),
                    ])->all())
                    ->required())
                ->all())
            ->action(function (array $data, CompetitionStanding $record): void {
                $orderedEntryIds = collect($data)->sortKeys()->values()->map(fn (mixed $id): string => (string) $id)->all();

                try {
                    app(CompetitionStandingOverrideService::class)->decide($record, $orderedEntryIds, $this->actor());
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('Urutan belum bisa disimpan')
                        ->body(collect($exception->errors())->flatten()->first())->send();

                    return;
                }

                Notification::make()->success()->title('Urutan disimpan')->send();
            });
    }

    private function clearTieDecisionAction(): Action
    {
        return Action::make('clearTieDecision')
            ->label('Batalkan urutan undian')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('danger')
            ->visible(fn (CompetitionStanding $record): bool => $record->decided_by_draw && $this->canDecideTie($record))
            ->requiresConfirmation()
            ->modalHeading('Batalkan urutan undian?')
            ->modalDescription('Tim-tim ini akan kembali tampil "Masih seri" sampai urutan baru diisi.')
            ->action(function (CompetitionStanding $record): void {
                try {
                    app(CompetitionStandingOverrideService::class)->clear($record, $this->actor());
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('Urutan belum bisa dibatalkan')
                        ->body(collect($exception->errors())->flatten()->first())->send();

                    return;
                }

                Notification::make()->success()->title('Urutan undian dibatalkan')->send();
            });
    }

    /** Whether the table on screen still misses results, so level teams are not a real tie yet. */
    #[Computed]
    public function tableAwaitsResults(): bool
    {
        $category = $this->selectedCategory();

        return $category !== null
            && app(CompetitionStandingOverrideService::class)->awaitsResults($category, $this->standingsQuery()->value('competition_group_id'));
    }

    private function canDecideTie(CompetitionStanding $record): bool
    {
        $actor = Filament::auth()->user();

        return $actor instanceof LtsUser
            && $actor->is_active
            && $actor->hasPermission('competitions.manage')
            && ! $record->category->isFinished();
    }

    /** @return Collection<int, CompetitionStanding> */
    private function tiedRows(CompetitionStanding $record): Collection
    {
        return app(CompetitionStandingOverrideService::class)->tiedGroupRows($record);
    }

    private function actor(): LtsUser
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof LtsUser, 403);

        return $actor;
    }

    /**
     * What still has to be drawn in every group of the selected age group, with the links to act on it.
     *
     * @return array{guide: array<string, mixed>, selectedGroupId: ?string, groupUrls: array<string, string>, leagueUrl: string}|null
     */
    #[Computed]
    public function drawGuide(): ?array
    {
        $category = $this->selectedCategory();
        $guide = $category === null ? null : app(CompetitionDrawGuide::class)->forCategory($category);

        if ($guide === null) {
            return null;
        }

        return [
            'guide' => $guide,
            'selectedGroupId' => $this->data['competition_group_id'] ?? null,
            'groupUrls' => collect($guide['groups'])->mapWithKeys(fn (array $section): array => [
                $section['id'] => self::getUrl(['filter' => [
                    'competition_id' => (string) $category->competition_id,
                    'competition_category_id' => (string) $category->getKey(),
                    'competition_group_id' => $section['id'],
                ]], panel: 'lts'),
            ])->all(),
            'leagueUrl' => CompetitionLeague::getUrl(['category' => $category->getKey()], panel: 'lts'),
        ];
    }

    /**
     * @return array{teams: int, matches_total: int, matches_completed: int, leader: ?string, leader_points: ?int, goals: int, goals_per_match: float, tied: int, awaits_results: bool}|null
     */
    #[Computed]
    public function summary(): ?array
    {
        $category = $this->selectedCategory();
        $standings = $this->standingsQuery()->get();

        if ($category === null || $standings->isEmpty()) {
            return null;
        }

        $matches = $category->matches()->where('status', '!=', CompetitionMatchStatus::Cancelled->value);
        $groupId = $standings->first()->competition_group_id;

        if ($groupId !== null) {
            $matches->where('competition_group_id', $groupId);
        }

        $leader = $standings->sortBy('rank')->first(fn (CompetitionStanding $row): bool => $row->played > 0);
        $goals = (int) $standings->sum('goals_for');
        $playedMatches = intdiv((int) $standings->sum('played'), 2);

        return [
            'teams' => $standings->count(),
            'matches_total' => (clone $matches)->count(),
            'matches_completed' => (clone $matches)->where('status', CompetitionMatchStatus::Completed->value)->count(),
            'leader' => $leader?->entry->participantLabel(),
            'leader_points' => $leader?->points,
            'goals' => $goals,
            'goals_per_match' => $playedMatches > 0 ? round($goals / $playedMatches, 1) : 0.0,
            'tied' => $this->tableAwaitsResults ? 0 : $standings->where('is_tied', true)->count(),
            'awaits_results' => $this->tableAwaitsResults,
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function validatedFilterState(array $state): array
    {
        $competitionId = $state['competition_id'] ?? null;
        $competition = filled($competitionId) && is_string($competitionId)
            ? Competition::query()->where('type', '!=', CompetitionType::Friendly->value)->whereKey($competitionId)->first()
            : null;

        $competition ??= Competition::query()
            ->where('type', '!=', CompetitionType::Friendly->value)
            ->orderByDesc('is_featured')
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [CompetitionStatus::Active->value])
            ->orderByDesc('created_at')->orderByDesc('id')
            ->first();

        if ($competition === null) {
            return [];
        }

        $categoryId = $state['competition_category_id'] ?? null;
        $categoryBelongs = filled($categoryId) && is_string($categoryId)
            && CompetitionCategory::query()->where('competition_id', $competition->getKey())->whereKey($categoryId)->exists();
        $categoryId = $categoryBelongs ? $categoryId : $this->firstCategoryId((string) $competition->getKey());

        $groupId = $state['competition_group_id'] ?? null;
        $groupBelongs = $categoryId !== null && filled($groupId) && is_string($groupId)
            && CompetitionGroup::query()->where('competition_category_id', $categoryId)->whereKey($groupId)->exists();

        return [
            'competition_id' => (string) $competition->getKey(),
            'competition_category_id' => $categoryId,
            'competition_group_id' => $groupBelongs ? $groupId : $this->firstGroupId($categoryId),
        ];
    }

    private function firstCategoryId(string $competitionId): ?string
    {
        $id = CompetitionCategory::query()->where('competition_id', $competitionId)
            ->orderBy('sort_order')->orderBy('name')->value('id');

        return $id === null ? null : (string) $id;
    }

    private function firstGroupId(?string $categoryId): ?string
    {
        if (blank($categoryId)) {
            return null;
        }

        $id = CompetitionGroup::query()->where('competition_category_id', $categoryId)
            ->orderBy('sort_order')->orderBy('name')->value('id');

        return $id === null ? null : (string) $id;
    }

    /** @return Builder<CompetitionStanding> */
    private function standingsQuery(): Builder
    {
        $category = $this->selectedCategory();
        if ($category === null) {
            return CompetitionStanding::query()->whereRaw('1 = 0');
        }

        $query = CompetitionStanding::query()->with(['entry.tenant', 'entry.tournamentTeam', 'category'])
            ->where('competition_category_id', $category->getKey());

        if ($category->groups()->exists()) {
            $groupId = $this->data['competition_group_id'] ?? null;
            $group = $groupId === null ? null : CompetitionGroup::query()
                ->where('competition_category_id', $category->getKey())->whereKey($groupId)->first();

            return $group === null
                ? $query->whereRaw('1 = 0')
                : $query->where('competition_group_id', $group->getKey());
        }

        return $query->whereNull('competition_group_id');
    }

    private function selectedCategory(): ?CompetitionCategory
    {
        $competitionId = $this->data['competition_id'] ?? null;
        $categoryId = $this->data['competition_category_id'] ?? null;
        if ($competitionId === null || $categoryId === null) {
            return null;
        }

        return CompetitionCategory::query()->where('competition_id', $competitionId)->whereKey($categoryId)->first();
    }

    private function emptyStateHeading(): string
    {
        if ($this->selectedCategory() === null) {
            return 'Pilih kompetisi dan kategori';
        }

        if ($this->selectedCategory()->groups()->exists() && blank($this->data['competition_group_id'] ?? null)) {
            return 'Pilih grup untuk melihat klasemen';
        }

        return 'Belum ada klasemen untuk pilihan ini';
    }
}
