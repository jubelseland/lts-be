<?php

namespace App\Exports;

use App\Exports\Concerns\HasProfessionalExcelPresentation;
use App\Models\AgeClass;
use App\Models\StudentLeaveRequest;
use App\Models\StudentSquadMembership;
use App\Models\TrainingPeriod;
use App\Models\User;
use App\Support\StudentValueLabel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;

class StudentLeaveExport extends SafeExcelValueBinder implements FromCollection, WithHeadings, WithStyles
{
    use HasProfessionalExcelPresentation;

    public function __construct(
        private readonly Builder $query,
        private readonly User $actor,
    ) {}

    /** @return Collection<int, array<int, mixed>> */
    public function collection(): Collection
    {
        $periods = TrainingPeriod::query()
            ->where('tenant_id', $this->actor->tenant_id)
            ->get(['name', 'start_date', 'end_date']);

        return $this->query
            ->select([
                'id',
                'tenant_id',
                'student_id',
                'start_date',
                'end_date',
                'status',
                'approval_source',
                'reason',
            ])
            ->setEagerLoads([])
            ->with([
                'student:id,name',
                'student.squadMemberships' => function (HasMany $membershipQuery): void {
                    $membershipQuery
                        ->where('status', StudentSquadMembership::STATUS_ACTIVE)
                        ->orderByDesc('starts_at')
                        ->with('squad:id,name,age_class_id', 'squad.ageClass:id,name,age');
                },
            ])
            ->get()
            ->map(function (StudentLeaveRequest $leave) use ($periods): array {
                $periodNames = $periods
                    ->filter(fn (TrainingPeriod $period): bool => $period->start_date <= $leave->end_date
                        && $period->end_date >= $leave->start_date)
                    ->pluck('name')
                    ->unique()
                    ->implode(', ');

                return [
                    $periodNames,
                    $leave->student?->name,
                    $leave->student?->squadMemberships->first()?->squad?->name,
                    $this->formatAgeClass($leave->student?->squadMemberships->first()?->squad?->ageClass),
                    $leave->start_date?->format('Y-m-d'),
                    $leave->end_date?->format('Y-m-d'),
                    StudentValueLabel::status($leave->status),
                    $this->approvalSourceLabel($leave->approval_source),
                    $leave->reason,
                ];
            });
    }

    public function headings(): array
    {
        return ['Periode', 'Nama siswa', 'Nama tim', 'Kelompok usia tim', 'Mulai izin', 'Selesai izin', 'Status', 'Sumber persetujuan', 'Alasan'];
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

    private function approvalSourceLabel(?string $source): ?string
    {
        return match ($source) {
            'admin' => 'Admin',
            'coach' => 'Coach',
            'auto' => 'Otomatis',
            default => StudentValueLabel::source($source),
        };
    }
}
