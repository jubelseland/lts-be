<?php

namespace App\Filament\App\Resources\EmployeeAttendances\Pages;

use App\Filament\App\Resources\EmployeeAttendances\EmployeeAttendanceResource;
use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Widgets\EmployeeAttendanceSummaryStats;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;

class ManageEmployeeAttendances extends ManageTenantRecords
{
    use ExposesTableToWidgets;

    protected static string $resource = EmployeeAttendanceResource::class;

    /** @return array<class-string> */
    protected function getHeaderWidgets(): array
    {
        return [EmployeeAttendanceSummaryStats::class];
    }

    public function attendanceSummaryAction(): Action
    {
        return Action::make('attendanceSummary')
            ->modalHeading(fn (array $arguments): string => 'Detail absensi - ' . ($arguments['person_name'] ?? ''))
            ->modalDescription('Pilih periode dan rentang tanggal untuk melihat rincian absensi.')
            ->modalWidth(Width::ThreeExtraLarge)
            ->schema(fn (array $arguments): array => [
                Select::make('training_period_id')
                    ->label('Periode')
                    ->options(EmployeeAttendanceResource::periodOptions())
                    ->default(EmployeeAttendanceResource::activeTrainingPeriod()?->getKey())
                    ->required()
                    ->searchable()
                    ->preload()
                    ->live(),
                Grid::make(2)
                    ->schema([
                        DatePicker::make('date_from')
                            ->label('Dari tanggal')
                            ->native(false)
                            ->live(),
                        DatePicker::make('date_until')
                            ->label('Sampai tanggal')
                            ->native(false)
                            ->afterOrEqual('date_from')
                            ->live(),
                    ]),
                Placeholder::make('summary')
                    ->label('')
                    ->content(fn (Get $get): HtmlString => EmployeeAttendanceResource::renderAttendanceSummary($arguments, $get))
                    ->columnSpanFull(),
            ])
            ->mountUsing(function (Schema $schema): void {
                $schema->fill([
                    'training_period_id' => EmployeeAttendanceResource::activeTrainingPeriod()?->getKey(),
                    'date_from' => null,
                    'date_until' => null,
                ]);
            })
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportAttendance')
                ->label('Export Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->url(fn (): string => route('employee-attendances.export', ['filters' => $this->getExportFilters()]), shouldOpenInNewTab: true)
                ->visible(fn (): bool => EmployeeAttendanceResource::canViewAny()),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    protected function getExportFilters(): array
    {
        $filters = [];
        $periodId = data_get($this->tableFilters, 'training_period_id.value');

        if (filled($periodId)) {
            $filters['training_period_id'] = ['value' => $periodId];
        }

        $dateRange = [];

        foreach (['date_from', 'date_until'] as $dateField) {
            $value = data_get($this->tableFilters, "date_range.{$dateField}");

            if (filled($value)) {
                $dateRange[$dateField] = $value;
            }
        }

        if ($dateRange !== []) {
            $filters['date_range'] = $dateRange;
        }

        foreach (['attendance_source', 'status', 'employee_role'] as $filter) {
            $value = data_get($this->tableFilters, "{$filter}.value");

            if (filled($value)) {
                $filters[$filter] = ['value' => $value];
            }
        }

        return $filters;
    }
}
