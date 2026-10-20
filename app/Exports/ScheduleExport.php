<?php

namespace App\Exports;

use App\Exports\Concerns\HasProfessionalExcelPresentation;
use App\Filament\App\Resources\Schedules\ScheduleResource;
use App\Models\TrainingScheduleTemplate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;

/** @implements FromCollection<int, array<int, mixed>> */
final class ScheduleExport extends SafeExcelValueBinder implements FromCollection, WithHeadings, WithStyles
{
    use HasProfessionalExcelPresentation;

    /** @param Builder<TrainingScheduleTemplate> $query */
    public function __construct(private readonly Builder $query) {}

    /** @return Collection<int, array<int, mixed>> */
    public function collection(): Collection
    {
        return $this->query
            ->select([
                'training_schedule_templates.id',
                'training_schedule_templates.training_period_id',
                'training_schedule_templates.squad_id',
                'training_schedule_templates.day_of_week',
                'training_schedule_templates.start_time',
                'training_schedule_templates.end_time',
                'training_schedule_templates.location',
                'training_schedule_templates.training_focus',
                'training_schedule_templates.is_active',
            ])
            ->with([
                'trainingPeriod:id,name',
                'squad:id,age_class_id,name',
                'squad.ageClass:id,name',
            ])
            ->orderBy('day_of_week')
            ->orderBy('start_time')
            ->orderBy('id')
            ->get()
            ->map(fn (TrainingScheduleTemplate $schedule): array => [
                $schedule->trainingPeriod?->name,
                $schedule->squad?->name,
                $schedule->squad?->ageClass?->name,
                ScheduleResource::dayOptions()[(int) $schedule->day_of_week] ?? $schedule->day_of_week,
                $schedule->start_time,
                $schedule->end_time,
                $schedule->location,
                $schedule->training_focus_id,
                $schedule->is_active ? 'Aktif' : 'Nonaktif',
            ]);
    }

    public function headings(): array
    {
        return ['Periode', 'Tim', 'Kelompok usia', 'Hari', 'Mulai', 'Selesai', 'Lokasi', 'Materi', 'Status'];
    }
}
