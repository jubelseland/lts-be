<?php

namespace App\Exports;

use App\Exports\Concerns\HasProfessionalExcelPresentation;
use App\Models\PlayerReport;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\User;
use App\Services\AttendanceSummaryService;
use App\Support\DocumentStorage;
use App\Support\StudentValueLabel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;

/** @implements FromCollection<int, array<int, mixed>> */
final class PlayerReportExport extends SafeExcelValueBinder implements FromCollection, WithHeadings, WithStyles
{
    use HasProfessionalExcelPresentation;

    /** @param Builder<PlayerReport> $query */
    public function __construct(private readonly Builder $query) {}

    /** @return Collection<int, array<int, mixed>> */
    public function collection(): Collection
    {
        $query = clone $this->query;
        $query->setEagerLoads([]);

        return $query
            ->with(['student.squadMemberships.squad.ageClass', 'trainingPeriod'])
            ->orderBy('player_reports.training_period_id')
            ->orderBy('player_reports.student_id')
            ->get()
            ->map(fn (PlayerReport $report): array => $this->mapReport($report));
    }

    public function headings(): array
    {
        return [
            'Kode siswa',
            'Nama lengkap',
            'Tim',
            'Kelompok usia',
            'Periode rapor',
            'Persentase absensi',
            'Nama file',
            'Link Raport',
            'Tanggal lahir',
            'Tempat lahir',
            'Agama',
            'NIK',
            'NISN',
            'Jenis kelamin',
            'Alamat',
            'No. telepon',
            'Tanggal bergabung',
        ];
    }

    /** @return array<int, mixed> */
    private function mapReport(PlayerReport $report): array
    {
        $user = auth()->user();
        $student = $report->student;
        $membership = $this->studentMembershipForReport($student, $report);
        $attendance = $user instanceof User && $student instanceof Student && $report->training_period_id !== null
            ? app(AttendanceSummaryService::class)->student(
                $user,
                $student,
                period: 'training_period',
                trainingPeriodId: (string) $report->training_period_id,
                includeLate: true,
                includeFormatted: true,
            )
            : null;

        return [
            $student?->student_code,
            $student?->name,
            $membership?->squad?->name,
            $membership?->squad?->ageClass?->name,
            $report->trainingPeriod?->name,
            $attendance['attendance_percentage_formatted'] ?? null,
            $report->original_name,
            DocumentStorage::temporaryUrl($report->file_path, $report->original_name, $report->mime_type),
            $student?->birth_date?->format('Y-m-d'),
            $student?->birth_place,
            StudentValueLabel::religion($student?->religion),
            $student?->nik,
            $student?->nisn,
            StudentValueLabel::gender($student?->gender),
            $student?->address,
            $student?->phone,
            $student?->join_date?->format('Y-m-d'),
        ];
    }

    private function studentMembershipForReport(?Student $student, PlayerReport $report): ?StudentSquadMembership
    {
        $period = $report->trainingPeriod;

        if ($student === null || $period === null) {
            return null;
        }

        return $student->squadMemberships
            ->filter(fn (StudentSquadMembership $membership): bool => $membership->starts_at->lte($period->end_date)
                && ($membership->ends_at === null || $membership->ends_at->gte($period->start_date)))
            ->sortByDesc(fn (StudentSquadMembership $membership): string => $membership->starts_at->toDateString())
            ->first();
    }
}
