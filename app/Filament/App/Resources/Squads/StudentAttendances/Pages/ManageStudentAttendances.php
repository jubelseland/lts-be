<?php

namespace App\Filament\App\Resources\Squads\StudentAttendances\Pages;

use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Resources\Squads\StudentAttendances\StudentAttendanceResource;
use App\Filament\App\Widgets\StudentAttendanceSummaryStats;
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

class ManageStudentAttendances extends ManageTenantRecords
{
    use ExposesTableToWidgets;

    protected static string $resource = StudentAttendanceResource::class;

    /** @return array<class-string> */
    protected function getHeaderWidgets(): array
    {
        return [StudentAttendanceSummaryStats::class];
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
                    ->options(StudentAttendanceResource::periodOptions())
                    ->default(StudentAttendanceResource::activeTrainingPeriod()?->getKey())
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
                    ->content(fn (Get $get): HtmlString => StudentAttendanceResource::renderAttendanceSummary($arguments, $get))
                    ->columnSpanFull(),
            ])
            ->mountUsing(function (Schema $schema, array $arguments): void {
                $periodId = data_get($this->tableFilters, 'training_period_id.value');
                $dateRange = $this->tableFilters['date_range'] ?? [];

                $schema->fill([
                    'training_period_id' => filled($periodId)
                        ? $periodId
                        : ($arguments['training_period_id'] ?? StudentAttendanceResource::activeTrainingPeriod()?->getKey()),
                    'date_from' => data_get($dateRange, 'date_from'),
                    'date_until' => data_get($dateRange, 'date_until'),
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
                ->url(fn (): string => route('student-attendances.export', ['filters' => $this->getExportFilters()]), shouldOpenInNewTab: true),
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

        if (filled(data_get($this->tableFilters, 'date_range.date_from')) || filled(data_get($this->tableFilters, 'date_range.date_until'))) {
            $filters['date_range'] = [
                'date_from' => data_get($this->tableFilters, 'date_range.date_from'),
                'date_until' => data_get($this->tableFilters, 'date_range.date_until'),
            ];
        }

        if (filled(data_get($this->tableFilters, 'status.value'))) {
            $filters['status'] = ['value' => data_get($this->tableFilters, 'status.value')];
        }

        foreach (['squad_id', 'age_class_id'] as $filter) {
            if (filled(data_get($this->tableFilters, "{$filter}.value"))) {
                $filters[$filter] = ['value' => data_get($this->tableFilters, "{$filter}.value")];
            }
        }

        return $filters;
    }
}
