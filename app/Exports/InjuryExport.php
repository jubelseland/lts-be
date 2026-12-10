<?php

namespace App\Exports;

use App\Exports\Concerns\HasProfessionalExcelPresentation;
use App\Models\AgeClass;
use App\Models\Injury;
use App\Models\StudentSquadMembership;
use App\Support\StudentValueLabel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;

class InjuryExport extends SafeExcelValueBinder implements FromCollection, WithHeadings, WithStyles
{
    use HasProfessionalExcelPresentation;

    public function __construct(private readonly Builder $query) {}

    /** @return Collection<int, array<int, mixed>> */
    public function collection(): Collection
    {
        return $this->query
            ->select([
                'id',
                'student_id',
                'category',
                'detail',
                'status',
                'review_note',
                'created_at',
            ])
            ->without(['student', 'reviewedBy'])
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
            ->map(function (Injury $injury): array {
                $membership = $injury->student?->squadMemberships->first();

                return [
                    $injury->created_at?->format('Y-m-d'),
                    $injury->student?->name,
                    $membership?->squad?->name,
                    $this->formatAgeClass($membership?->squad?->ageClass),
                    $injury->category,
                    $injury->detail,
                    StudentValueLabel::status($injury->status),
                    $injury->review_note,
                ];
            });
    }

    public function headings(): array
    {
        return ['Tanggal laporan', 'Nama siswa', 'Nama tim', 'Kelompok usia tim', 'Kategori cedera', 'Keterangan', 'Status', 'Catatan keputusan'];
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
}
