<?php

namespace App\Filament\Platform\Concerns;

use Filament\Actions\Action;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\View\PanelsRenderHook;

/**
 * Orders a list page as filters, summary widgets, tabs, then table.
 * The table must use `FiltersLayout::Hidden` so the filters are not rendered twice.
 */
trait HasFiltersAboveSummary
{
    /** @return array<class-string> */
    abstract protected function getSummaryWidgets(): array;

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Filter')
                ->key('table-filters')
                ->headerActions([
                    Action::make('resetFilters')
                        ->label('Atur ulang filter')
                        ->link()
                        ->color('danger')
                        ->action(fn () => $this->resetTableFiltersForm()),
                ])
                ->schema([EmbeddedSchema::make('tableFiltersForm')]),
            Grid::make(1)->schema(fn (): array => $this->getWidgetsSchemaComponents($this->getSummaryWidgets())),
            $this->getTabsContentComponent(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
            EmbeddedTable::make(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
        ]);
    }
}
