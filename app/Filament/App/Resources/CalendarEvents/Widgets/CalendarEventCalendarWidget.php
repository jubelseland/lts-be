<?php

namespace App\Filament\App\Resources\CalendarEvents\Widgets;

use App\Filament\App\Resources\CalendarEvents\CalendarEventResource;
use App\Models\CalendarEvent;
use App\Models\User;
use App\Services\CalendarEventService;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Guava\Calendar\Enums\CalendarViewType;
use Guava\Calendar\Filament\Actions\CreateAction;
use Guava\Calendar\Filament\Actions\DeleteAction;
use Guava\Calendar\Filament\Actions\EditAction;
use Guava\Calendar\Filament\CalendarWidget;
use Guava\Calendar\ValueObjects\DateClickInfo;
use Guava\Calendar\ValueObjects\DateSelectInfo;
use Guava\Calendar\ValueObjects\FetchInfo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

class CalendarEventCalendarWidget extends CalendarWidget
{
    protected CalendarViewType $calendarView = CalendarViewType::DayGridMonth;

    protected bool $dateClickEnabled = true;

    protected bool $dateSelectEnabled = true;

    protected bool $eventClickEnabled = true;

    protected ?string $defaultEventClickAction = 'edit';

    protected ?string $locale = 'id';

    // App locale is `id`; guava/calendar ships no Indonesian lang file, so the
    // default `__('guava-calendar::translations.heading')` would render the raw key.
    // Page title already says "Kalender", so hide the widget heading.
    protected string | HtmlString | null | bool $heading = false;

    /** @return Builder<CalendarEvent> */
    protected function getEvents(FetchInfo $info): Builder
    {
        $user = auth()->user();
        $tenantId = $user instanceof User ? $user->tenant_id : null;

        return CalendarEvent::query()
            ->when(
                $tenantId !== null,
                fn (Builder $query): Builder => $query->where('tenant_id', $tenantId),
                fn (Builder $query): Builder => $query->whereKey('__no_tenant__'),
            )
            ->whereDate('end_date', '>=', $info->start->toDateString())
            ->whereDate('start_date', '<=', $info->end->toDateString())
            ->orderBy('start_date');
    }

    protected function onDateClick(DateClickInfo $info): void
    {
        if (! CalendarEventResource::canCreate()) {
            return;
        }

        $this->mountAction('createCalendarEvent');
    }

    protected function onDateSelect(DateSelectInfo $info): void
    {
        if (! CalendarEventResource::canCreate()) {
            return;
        }

        $this->mountAction('createCalendarEvent');
    }

    public function createCalendarEventAction(): CreateAction
    {
        return $this->createAction(CalendarEvent::class)
            ->label('Tambah Event')
            ->modalHeading('Tambah Event Kalender')
            ->visible(fn (): bool => CalendarEventResource::canCreate())
            ->mountUsing(function (Schema $schema, ?DateClickInfo $dateClick, ?DateSelectInfo $dateSelect): void {
                $startDate = null;
                $endDate = null;

                if ($dateClick instanceof DateClickInfo) {
                    $startDate = $dateClick->date->toDateString();
                    $endDate = $startDate;
                }

                if ($dateSelect instanceof DateSelectInfo) {
                    $startDate = $dateSelect->start->toDateString();
                    // Select end is exclusive for all-day ranges.
                    $endDate = $dateSelect->end->copy()->subSecond()->toDateString();
                }

                $schema->fill([
                    'title' => null,
                    'type' => CalendarEvent::TYPE_HOLIDAY,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'affects_training' => true,
                    'notes' => null,
                ]);
            })
            ->using(function (array $data): CalendarEvent {
                $user = auth()->user();
                abort_unless($user instanceof User, 403);

                return app(CalendarEventService::class)->create($user, $data);
            })
            ->successNotification(
                Notification::make()
                    ->success()
                    ->title('Event kalender berhasil dibuat'),
            );
    }

    public function editAction(): EditAction
    {
        return EditAction::make()
            ->label('Edit')
            ->modalHeading('Edit Event Kalender')
            ->visible(fn (?Model $record): bool => $record instanceof CalendarEvent
                && CalendarEventResource::canEdit($record))
            ->using(function (Model $record, array $data): CalendarEvent {
                $user = auth()->user();
                abort_unless($user instanceof User, 403);
                abort_unless($record instanceof CalendarEvent, 404);

                return app(CalendarEventService::class)->update($user, (string) $record->getKey(), $data);
            })
            ->successNotification(
                Notification::make()
                    ->success()
                    ->title('Event kalender diperbarui'),
            )
            ->extraModalFooterActions([
                $this->deleteAction(),
            ]);
    }

    public function deleteAction(): DeleteAction
    {
        return DeleteAction::make()
            ->label('Hapus')
            ->visible(fn (?Model $record): bool => $record instanceof CalendarEvent
                && CalendarEventResource::canDelete($record))
            ->successNotification(
                Notification::make()
                    ->success()
                    ->title('Event kalender dihapus'),
            );
    }

    public function defaultSchema(Schema $schema): Schema
    {
        return $schema->components(CalendarEventResource::calendarFormComponents());
    }
}
