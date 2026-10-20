<?php

namespace App\Exports;

use App\Exports\Concerns\HasProfessionalExcelPresentation;
use App\Filament\App\Resources\Squads\StudentAttendances\StudentAttendanceResource;
use App\Models\AgeClass;
use App\Models\StudentAttendanceEntry;
use App\Models\User;
use App\Support\StudentValueLabel;
use App\Support\TenantTimezone;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;

class StudentAttendanceExport extends SafeExcelValueBinder implements FromCollection, WithHeadings, WithStyles
{
    use HasProfessionalExcelPresentation;

    public function __construct(
        private readonly Builder $query,
        private readonly User $actor,
    ) {}

    /** @return Collection<int, array<int, mixed>> */
    public function collection(): Collection
    {
        return $this->query
            ->select([
                'id',
                'training_session_id',
                'student_id',
                'status',
                'source',
                'checked_at',
                'notes',
            ])
            ->setEagerLoads([])
            ->with([
                'trainingSession:id,training_period_id,squad_id,session_date,status,attendance_closed_at',
                'trainingSession.trainingPeriod:id,name',
                'trainingSession.squad:id,name,age_class_id',
                'trainingSession.squad.ageClass:id,name,age',
                'student:id,name',
            ])
            ->get()
            ->map(fn (StudentAttendanceEntry $entry): array => [
                $entry->trainingSession?->trainingPeriod?->name,
                $entry->trainingSession?->session_date?->format('Y-m-d'),
                $entry->student?->name,
                $entry->trainingSession?->squad?->name,
                $this->formatAgeClass($entry->trainingSession?->squad?->ageClass),
                StudentAttendanceResource::sessionStatusLabel($entry->trainingSession),
                StudentValueLabel::status($entry->status),
                StudentValueLabel::source($entry->source),
                $this->formatTimestamp($entry->checked_at),
                $entry->notes,
            ]);
    }

    public function headings(): array
    {
        return ['Periode', 'Tanggal sesi', 'Nama siswa', 'Nama tim', 'Kelompok usia tim', 'Status sesi', 'Status absensi', 'Sumber', 'Waktu dicatat', 'Catatan'];
    }

    private function formatAgeClass(?AgeClass $ageClass): ?string
    {
        if ($ageClass === null) {
            return null;
        }

        return $ageClass->age === null
            ? $ageClass->name
            : sprintf('%s (U-%d)', $ageClass->name, $ageClass->age);
    }

    private function formatTimestamp(?CarbonInterface $date): ?string
    {
        return $date === null
            ? null
            : CarbonImmutable::instance($date)->setTimezone(TenantTimezone::forUser($this->actor))->format('Y-m-d H:i:s');
    }
}
