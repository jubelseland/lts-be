<?php

namespace App\Filament\Lts\Pages;

use App\Enums\CompetitionMatchStatus;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\CompetitionMatchResource;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\LtsUser;
use App\Services\MatchLiveSnapshotService;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** @property-read Schema $form */
class MatchMonitor extends Page
{
    protected static ?string $slug = 'match-monitor';

    protected static ?string $navigationLabel = 'Match Monitor';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRadio;

    protected static string | UnitEnum | null $navigationGroup = 'Kompetisi';

    protected static ?int $navigationSort = 4;

    protected static ?string $title = 'Match Monitor';

    protected string $view = 'filament.lts.pages.match-monitor';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @return array<string> */
    public static function getNavigationItemActiveRoutePattern(): array
    {
        return [static::getRouteName(), CompetitionMatchResource::getRouteBaseName() . '.operations'];
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('competition')
                ->label('Kompetisi')
                ->placeholder('Semua kompetisi')
                ->options(fn (): array => $this->competitionOptions(app(MatchLiveSnapshotService::class)))
                ->searchable()
                ->native(false)
                ->live()
                ->afterStateUpdated(fn (Set $set): mixed => $set('category', null)),
            Select::make('category')
                ->label('Kategori usia')
                ->placeholder('Semua kategori')
                ->options(fn (Get $get): array => $this->categoryOptions(
                    app(MatchLiveSnapshotService::class),
                    filled($get('competition')) ? (string) $get('competition') : null,
                ))
                ->searchable()
                ->native(false)
                ->live()
                ->disabled(fn (Get $get): bool => blank($get('competition')))
                ->helperText(fn (Get $get): ?string => blank($get('competition'))
                    ? 'Pilih kompetisi untuk menyaring kategori usia.'
                    : null),
            Select::make('status')
                ->label('Status pertandingan')
                ->placeholder('Semua status')
                ->options(fn (): array => $this->statusOptions())
                ->native(false)
                ->live(),
        ])->columns(['default' => 1, 'sm' => 2, 'xl' => 3])->statePath('data');
    }

    public function resetFilters(): void
    {
        $this->form->fill([
            'competition' => null,
            'category' => null,
            'status' => null,
        ]);
    }

    public function hasActiveFilters(): bool
    {
        return filled($this->data['competition'] ?? null)
            || filled($this->data['category'] ?? null)
            || filled($this->data['status'] ?? null);
    }

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof LtsUser && $user->is_active && $user->hasPermission('matches.view');
    }

    /** @return array<string, string> */
    public function competitionOptions(MatchLiveSnapshotService $snapshots): array
    {
        return $snapshots->competitions()->mapWithKeys(
            fn (Competition $competition): array => [(string) $competition->getKey() => $competition->name],
        )->all();
    }

    /** @return array<string, string> */
    public function categoryOptions(MatchLiveSnapshotService $snapshots, ?string $competition = null): array
    {
        return $snapshots->categories($competition)->mapWithKeys(
            fn (CompetitionCategory $category): array => [(string) $category->getKey() => $category->name],
        )->all();
    }

    /** @return array<string, string> */
    public function statusOptions(): array
    {
        return collect([
            CompetitionMatchStatus::Live,
            CompetitionMatchStatus::AwaitingResult,
            CompetitionMatchStatus::Scheduled,
            CompetitionMatchStatus::Completed,
        ])->mapWithKeys(fn (CompetitionMatchStatus $status): array => [$status->value => $status->getLabel()])->all();
    }

    /** @return list<array<string, mixed>> */
    public function snapshots(MatchLiveSnapshotService $snapshots): array
    {
        $filters = [
            'competition' => $this->data['competition'] ?? null,
            'category' => $this->data['category'] ?? null,
            'status' => isset($this->data['status'], $this->statusOptions()[$this->data['status']])
                ? $this->data['status']
                : null,
        ];

        return $snapshots->monitor($filters);
    }

    public function operationsUrl(string $matchId): string
    {
        return CompetitionMatchResource::getUrl('operations', ['record' => $matchId]);
    }

    public function canOpenOperations(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof LtsUser && $user->hasAnyPermission('matches.view', 'matches.manage');
    }
}
