<?php

namespace App\Filament\Lts\Pages;

use App\Enums\CompetitionType;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionGroup;
use App\Models\CompetitionStanding;
use App\Models\LtsUser;
use App\Services\StandingsService;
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
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use UnitEnum;

/**
 * @property-read Schema $form
 */
class CompetitionStandings extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'standings';

    protected static ?string $navigationLabel = 'Klasemen';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedTrophy;

    protected static string | UnitEnum | null $navigationGroup = 'Kompetisi';

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'Klasemen';

    protected string $view = 'filament.lts.pages.competition-standings-page';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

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
                ->options(fn (): array => Competition::query()
                    ->where('type', '!=', CompetitionType::Friendly->value)
                    ->orderByDesc('created_at')->orderByDesc('id')->limit(5)->pluck('name', 'id')->all())
                ->getSearchResultsUsing(fn (string $search): array => Competition::query()
                    ->where('type', '!=', CompetitionType::Friendly->value)
                    ->whereRaw('LOWER(name) LIKE ?', ['%' . Str::lower($search) . '%'])
                    ->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                ->getOptionLabelUsing(fn ($value): ?string => Competition::query()->where('type', '!=', CompetitionType::Friendly->value)->whereKey($value)->value('name'))
                ->afterStateUpdated(function (Set $set): void {
                    $set('competition_category_id', null);
                    $set('competition_group_id', null);
                })
                ->required(),
            Select::make('competition_category_id')->label('Kelompok usia')->searchable()->live()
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
                ->afterStateUpdated(fn (Set $set): mixed => $set('competition_group_id', null))
                ->required(),
            Select::make('competition_group_id')->label('Grup')->searchable()
                ->visible(fn (Get $get): bool => filled($get('competition_category_id'))
                    && CompetitionCategory::query()->whereKey($get('competition_category_id'))->whereHas('groups')->exists())
                ->disabled(fn (Get $get): bool => blank($get('competition_category_id')))
                ->getSearchResultsUsing(fn (Get $get, string $search): array => CompetitionGroup::query()
                    ->where('competition_category_id', $get('competition_category_id'))
                    ->whereRaw('LOWER(name) LIKE ?', ['%' . Str::lower($search) . '%'])
                    ->orderBy('sort_order')->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                ->getOptionLabelUsing(fn (Get $get, $value): ?string => CompetitionGroup::query()
                    ->where('competition_category_id', $get('competition_category_id'))->whereKey($value)->value('name'))
                ->required(fn (Get $get): bool => filled($get('competition_category_id'))
                    && CompetitionCategory::query()->whereKey($get('competition_category_id'))->whereHas('groups')->exists()),
        ])->columns(3)->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([View::make('filament.lts.pages.competition-standings')->columnSpanFull()]);
    }

    public function table(Table $table): Table
    {
        return $table->query(fn (): Builder => $this->standingsQuery())
            ->columns([
                TextColumn::make('rank')->label('Pos')->sortable(),
                TextColumn::make('entry.participant_label')->label('Tim - SSB')->state(fn (CompetitionStanding $record): string => $record->entry->participantLabel())->wrap(),
                TextColumn::make('played')->label('P'),
                TextColumn::make('wins')->label('M'),
                TextColumn::make('draws')->label('S'),
                TextColumn::make('losses')->label('K'),
                TextColumn::make('goals_for')->label('GM'),
                TextColumn::make('goals_against')->label('GK'),
                TextColumn::make('goal_difference')->label('SG')->sortable(),
                TextColumn::make('points')->label('Poin')->sortable(),
                TextColumn::make('is_tied')->label('Keterangan')->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Masih seri' : '')
                    ->color('warning')->placeholder('—'),
            ])
            ->defaultSort('rank')
            ->paginated([25, 50, 100])
            ->emptyStateHeading(fn (): string => $this->emptyStateHeading())
            ->emptyStateDescription('Klasemen dihitung dari hasil resmi pertandingan yang sudah dikonfirmasi.');
    }

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('rebuildStandings')
                ->label('Bangun Ulang Klasemen')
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

                    $groupId = $this->data['competition_group_id'] ?? null;
                    if ($groupId !== null) {
                        $group = CompetitionGroup::query()->where('competition_category_id', $category->getKey())->whereKey($groupId)->firstOrFail();
                        app(StandingsService::class)->rebuildGroup($group);
                    } else {
                        app(StandingsService::class)->rebuildCategory($category);
                    }

                    Notification::make()->success()->title('Klasemen berhasil dibangun ulang.')->send();
                }),
        ];
    }

    /** @return Builder<CompetitionStanding> */
    private function standingsQuery(): Builder
    {
        $category = $this->selectedCategory();
        if ($category === null) {
            return CompetitionStanding::query()->whereRaw('1 = 0');
        }

        $query = CompetitionStanding::query()->with(['entry.tenant', 'entry.tournamentTeam'])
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

    private function currentLtsUser(): ?LtsUser
    {
        $user = Filament::auth()->user();

        return $user instanceof LtsUser ? $user : null;
    }
}
