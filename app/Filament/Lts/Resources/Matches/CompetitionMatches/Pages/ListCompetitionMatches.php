<?php

namespace App\Filament\Lts\Resources\Matches\CompetitionMatches\Pages;

use App\Enums\CompetitionMatchStatus;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\CompetitionMatchResource;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\Widgets\CompetitionMatchSummaryStats;
use App\Models\CompetitionMatch;
use App\Services\MatchLiveSnapshotService;
use Closure;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Livewire\Attributes\Url;

class ListCompetitionMatches extends ListRecords
{
    use ExposesTableToWidgets;

    public const VIEW_TABLE = 'tabel';

    public const VIEW_CARDS = 'kartu';

    protected static string $resource = CompetitionMatchResource::class;

    protected static ?string $title = 'Match Monitor';

    #[Url(as: 'tampilan')]
    public string $viewMode = self::VIEW_TABLE;

    /** @var array<string, array<string, mixed>>|null */
    protected ?array $cardSnapshots = null;

    public function isCardView(): bool
    {
        return $this->viewMode === self::VIEW_CARDS;
    }

    public function mount(): void
    {
        parent::mount();

        $this->rebuildTable();
    }

    public function updatedViewMode(): void
    {
        if (! in_array($this->viewMode, [self::VIEW_TABLE, self::VIEW_CARDS], true)) {
            $this->viewMode = self::VIEW_TABLE;
        }

        $this->resetPage();
        $this->rebuildTable();
    }

    public function updatedActiveTab(): void
    {
        parent::updatedActiveTab();

        $this->rebuildTable();
    }

    /**
     * Tabel dibangun saat boot, sebelum mode tampilan dan tab aktif diterapkan,
     * sehingga kolom, grid kartu, dan polling harus disusun ulang setelahnya.
     */
    private function rebuildTable(): void
    {
        $this->cardSnapshots = null;
        $this->bootedInteractsWithTable();

        if (! in_array($this->tableRecordsPerPage, $this->getTable()->getPaginationPageOptions())) {
            $this->tableRecordsPerPage = $this->getDefaultTableRecordsPerPageSelectOption();
        }
    }

    /** @return array<string, mixed> */
    public function snapshotFor(CompetitionMatch $record): array
    {
        if ($this->cardSnapshots === null) {
            $records = $this->getTableRecords();
            $items = $records instanceof Paginator ? $records->items() : $records->all();

            $this->cardSnapshots = app(MatchLiveSnapshotService::class)->forMatches(new EloquentCollection($items));
        }

        return $this->cardSnapshots[(string) $record->getKey()]
            ?? app(MatchLiveSnapshotService::class)->forMatch($record);
    }

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        $statuses = fn (CompetitionMatchStatus ...$statuses): Closure => fn (Builder $query): Builder => $query->whereIn('status', array_map(
            fn (CompetitionMatchStatus $status): string => $status->value,
            $statuses,
        ));

        return [
            'semua' => Tab::make('Semua')->icon(Heroicon::OutlinedRectangleStack),
            'live' => Tab::make('Live')->icon(Heroicon::OutlinedPlayCircle)
                ->modifyQueryUsing($statuses(CompetitionMatchStatus::Live, CompetitionMatchStatus::AwaitingResult)),
            'terjadwal' => Tab::make('Terjadwal')->icon(Heroicon::OutlinedCalendarDays)
                ->modifyQueryUsing($statuses(CompetitionMatchStatus::Scheduled)),
            'selesai' => Tab::make('Selesai')->icon(Heroicon::OutlinedCheckCircle)
                ->modifyQueryUsing($statuses(CompetitionMatchStatus::Completed)),
            'draf' => Tab::make('Draf')->icon(Heroicon::OutlinedPencilSquare)
                ->modifyQueryUsing($statuses(CompetitionMatchStatus::Draft)),
            'ditunda_batal' => Tab::make('Ditunda & batal')->icon(Heroicon::OutlinedExclamationTriangle)
                ->modifyQueryUsing($statuses(CompetitionMatchStatus::Postponed, CompetitionMatchStatus::Cancelled)),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.lts.resources.matches.competition-matches.view-mode-switcher'),
            $this->getTabsContentComponent(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
            EmbeddedTable::make(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
        ]);
    }

    /** @return array<class-string> */
    protected function getHeaderWidgets(): array
    {
        return [CompetitionMatchSummaryStats::class];
    }
}
