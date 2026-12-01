<?php

namespace App\Filament\Lts\Pages;

use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionPlayerStatistic;
use App\Models\LtsUser;
use App\Services\PlayerStatisticsService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use UnitEnum;

/** @property-read Schema $form */
class CompetitionStatistics extends Page implements HasTable
{
    use InteractsWithTable;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'statistics';

    protected static ?string $navigationLabel = 'Statistik Pemain';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string | UnitEnum | null $navigationGroup = 'Kompetisi';

    protected static ?int $navigationSort = 10;

    protected static ?string $title = 'Statistik Pemain';

    protected string $view = 'filament.lts.pages.competition-statistics';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public string $activeTab = 'scorers';

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof LtsUser && $user->is_active && $user->hasPermission('statistics.view');
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('competition_id')->label('Kompetisi')->searchable()->live()
                ->getSearchResultsUsing(fn (string $search): array => Competition::query()
                    ->whereRaw('LOWER(name) LIKE ?', ['%' . Str::lower($search) . '%'])
                    ->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                ->getOptionLabelUsing(fn ($value): ?string => Competition::query()->whereKey($value)->value('name'))
                ->afterStateUpdated(fn (Set $set): mixed => $set('competition_category_id', null))
                ->required(),
            Select::make('competition_category_id')->label('Kelompok usia')->searchable()->live()
                ->disabled(fn (Get $get): bool => blank($get('competition_id')))
                ->getSearchResultsUsing(fn (Get $get, string $search): array => CompetitionCategory::query()
                    ->where('competition_id', $get('competition_id'))
                    ->whereRaw('LOWER(name) LIKE ?', ['%' . Str::lower($search) . '%'])
                    ->orderBy('sort_order')->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                ->getOptionLabelUsing(fn (Get $get, $value): ?string => CompetitionCategory::query()
                    ->where('competition_id', $get('competition_id'))->whereKey($value)->value('name'))
                ->required(),
        ])->columns(2)->statePath('data');
    }

    public function selectTab(string $tab): void
    {
        abort_unless(in_array($tab, ['scorers', 'discipline', 'appearances'], true), 404);
        $this->activeTab = $tab;
        $this->resetTable();
    }

    public function table(Table $table): Table
    {
        return $table->query(fn (): Builder => $this->statisticsQuery())
            ->columns($this->columns())
            ->paginated([25, 50, 100])
            ->defaultSort($this->sortColumn(), $this->sortDirection())
            ->emptyStateHeading(fn (): string => $this->selectedCategory() === null ? 'Pilih kompetisi dan kategori' : 'Belum ada statistik resmi')
            ->emptyStateDescription('Statistik dihitung dari susunan pemain dan peristiwa pada pertandingan yang hasilnya telah dikonfirmasi.');
    }

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('rebuildPlayerStatistics')
                ->label('Bangun Ulang Statistik')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->requiresConfirmation()
                ->visible(fn (): bool => $this->currentLtsUser()?->hasPermission('statistics.rebuild') ?? false)
                ->action(function (): void {
                    abort_unless($this->currentLtsUser()?->hasPermission('statistics.rebuild') === true, 403);
                    $category = $this->selectedCategory();
                    if ($category === null) {
                        throw new NotFoundHttpException;
                    }

                    app(PlayerStatisticsService::class)->rebuildCategory($category);
                    $this->resetTable();
                    Notification::make()->success()->title('Statistik pemain berhasil dibangun ulang.')->send();
                }),
        ];
    }

    /** @return Builder<CompetitionPlayerStatistic> */
    private function statisticsQuery(): Builder
    {
        $category = $this->selectedCategory();
        if ($category === null) {
            return CompetitionPlayerStatistic::query()->whereRaw('1 = 0');
        }

        $query = CompetitionPlayerStatistic::query()->select('competition_player_statistics.*')
            ->leftJoin('competition_rosters as statistics_rosters', 'statistics_rosters.id', '=', 'competition_player_statistics.competition_roster_id')
            ->leftJoin('students as statistics_students', 'statistics_students.id', '=', 'statistics_rosters.student_id')
            ->with(['roster.student', 'roster.entry.tenant', 'roster.entry.tournamentTeam'])
            ->where('competition_category_id', $category->getKey());

        if ($this->activeTab === 'scorers') {
            return $query->selectRaw('(1 + (SELECT COUNT(*) FROM competition_player_statistics AS higher_statistics WHERE higher_statistics.competition_category_id = competition_player_statistics.competition_category_id AND higher_statistics.goals > competition_player_statistics.goals)) AS scorer_rank')
                ->where('goals', '>', 0)->orderByDesc('goals')->orderBy('statistics_students.name')->orderBy('competition_roster_id');
        }

        if ($this->activeTab === 'discipline') {
            return $query->orderByRaw('(second_yellow_reds + straight_red_cards) DESC')
                ->orderByDesc('second_yellow_reds')->orderByDesc('yellow_cards')->orderBy('statistics_students.name')->orderBy('competition_roster_id')
                ->whereRaw('(yellow_cards + second_yellow_reds + straight_red_cards) > 0');
        }

        return $query->where('appearances', '>', 0)->orderByDesc('appearances')->orderByDesc('starts')
            ->orderBy('statistics_students.name')->orderBy('competition_roster_id');
    }

    /** @return list<TextColumn> */
    private function columns(): array
    {
        $columns = [];
        if ($this->activeTab === 'scorers') {
            $columns[] = TextColumn::make('scorer_rank')->label('Pos')->sortable();
        }

        $columns[] = TextColumn::make('roster.student.name')->label('Siswa')->state(fn (CompetitionPlayerStatistic $record): string => $record->roster->studentName())->searchable()->wrap();
        $columns[] = TextColumn::make('roster.entry.participant_label')
            ->label('Tim - SSB')
            ->state(fn (CompetitionPlayerStatistic $record): string => $record->roster->entry->participantLabel())
            ->wrap();

        if ($this->activeTab === 'scorers') {
            $columns[] = TextColumn::make('goals')->label('Gol')->sortable();
            $columns[] = TextColumn::make('own_goals')->label('Gol bunuh diri');
        } elseif ($this->activeTab === 'discipline') {
            $columns[] = TextColumn::make('yellow_cards')->label('Kuning');
            $columns[] = TextColumn::make('second_yellow_reds')->label('Merah (kuning kedua)');
            $columns[] = TextColumn::make('straight_red_cards')->label('Merah langsung');
            $columns[] = TextColumn::make('red_card_total')->label('Total merah')
                ->state(fn (CompetitionPlayerStatistic $record): int => $record->second_yellow_reds + $record->straight_red_cards);
        } else {
            $columns[] = TextColumn::make('appearances')->label('Tampil')->sortable();
            $columns[] = TextColumn::make('starts')->label('Starter');
            $columns[] = TextColumn::make('substitute_appearances')->label('Masuk sebagai pengganti');
        }

        return $columns;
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

    private function sortColumn(): string
    {
        return match ($this->activeTab) {
            'discipline' => 'yellow_cards',
            'appearances' => 'appearances',
            default => 'goals',
        };
    }

    private function sortDirection(): string
    {
        return 'desc';
    }

    private function currentLtsUser(): ?LtsUser
    {
        $user = Filament::auth()->user();

        return $user instanceof LtsUser ? $user : null;
    }
}
