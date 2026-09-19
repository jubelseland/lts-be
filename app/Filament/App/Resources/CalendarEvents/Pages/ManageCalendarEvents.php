<?php

namespace App\Filament\App\Resources\CalendarEvents\Pages;

use App\Filament\App\Resources\CalendarEvents\CalendarEventResource;
use App\Filament\App\Resources\CalendarEvents\Widgets\CalendarEventCalendarWidget;
use App\Filament\App\Resources\Pages\ManageTenantRecords;
use Filament\Schemas\Schema;

class ManageCalendarEvents extends ManageTenantRecords
{
    protected static string $resource = CalendarEventResource::class;

    protected function getHeaderActions(): array
    {
        // Calendar-first: create via date click / drag-select on the widget.
        return [];
    }

    /**
     * @return array<class-string>
     */
    protected function getHeaderWidgets(): array
    {
        return [
            CalendarEventCalendarWidget::class,
        ];
    }

    public function content(Schema $schema): Schema
    {
        // Hide the table list; the calendar widget is the primary surface.
        return $schema->components([]);
    }
}
