<?php

namespace App\Filament\App\Resources\EmployeeLeaves\Pages;

use App\Filament\App\Resources\EmployeeLeaves\EmployeeLeaveResource;
use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Widgets\EmployeeLeaveSummaryStats;
use App\Models\User;
use App\Services\EmployeeLeaveService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Support\Icons\Heroicon;

class ManageEmployeeLeaves extends ManageTenantRecords
{
    use ExposesTableToWidgets;

    protected static string $resource = EmployeeLeaveResource::class;

    /** @return array<class-string> */
    protected function getHeaderWidgets(): array
    {
        return [EmployeeLeaveSummaryStats::class];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportExcel')
                ->label('Export Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->url(fn (): string => route('employee-leaves.export', ['filters' => $this->getExportFilters()]), shouldOpenInNewTab: true),
            Action::make('createLeave')
                ->label('Ajukan Izin')
                ->icon(Heroicon::OutlinedPlus)
                ->schema(EmployeeLeaveResource::createFormComponents())
                ->visible(fn (): bool => EmployeeLeaveResource::canCreate())
                ->action(function (array $data): void {
                    $user = auth()->user();
                    abort_unless($user instanceof User, 403);

                    app(EmployeeLeaveService::class)->createForWeb($user, $data);
                    Notification::make()->success()->title('Izin Official diajukan')->send();
                }),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    protected function getExportFilters(): array
    {
        $filters = [];

        if (filled(data_get($this->tableFilters, 'date_range.date_from')) || filled(data_get($this->tableFilters, 'date_range.date_until'))) {
            $filters['date_range'] = [
                'date_from' => data_get($this->tableFilters, 'date_range.date_from'),
                'date_until' => data_get($this->tableFilters, 'date_range.date_until'),
            ];
        }

        if (filled(data_get($this->tableFilters, 'status.value'))) {
            $filters['status'] = [
                'value' => data_get($this->tableFilters, 'status.value'),
            ];
        }

        foreach (['training_period_id', 'leave_type', 'employee_role'] as $filter) {
            if (filled(data_get($this->tableFilters, "{$filter}.value"))) {
                $filters[$filter] = [
                    'value' => data_get($this->tableFilters, "{$filter}.value"),
                ];
            }
        }

        return $filters;
    }
}
