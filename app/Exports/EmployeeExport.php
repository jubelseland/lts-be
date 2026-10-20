<?php

namespace App\Exports;

use App\Exports\Concerns\HasProfessionalExcelPresentation;
use App\Filament\App\Resources\Employees\EmployeeResource;
use App\Filament\App\Resources\Squads\SquadResource;
use App\Models\Employee;
use App\Models\Squad;
use App\Models\User;
use App\Support\EmailNormalizer;
use App\Support\StudentValueLabel;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;

final class EmployeeExport extends SafeExcelValueBinder implements FromCollection, WithHeadings, WithStyles
{
    use HasProfessionalExcelPresentation;

    /** @param array<string, mixed> $filters */
    public function __construct(private readonly User $actor, private readonly array $filters = []) {}

    /** @return Collection<int, array<int, mixed>> */
    public function collection(): Collection
    {
        $query = Employee::query()
            ->where('tenant_id', $this->actor->tenant_id)
            ->with([
                'user.roles',
                'coachProfile.squads.ageClass',
            ]);

        EmployeeResource::applyExportFilters($query, $this->filters, $this->actor);

        return $query->get()
            ->map(function (Employee $employee): array {
                $squads = $employee->coachProfile?->squads ?? collect();

                return [
                    $employee->full_name,
                    $employee->employee_number,
                    $employee->nik,
                    $employee->ktp_number,
                    $employee->kta_number,
                    $employee->coachProfile?->license_number,
                    $squads->pluck('code')->join(', '),
                    $squads->pluck('name')->join(', '),
                    $squads
                        ->map(fn (Squad $squad): string => SquadResource::ageClassLabel($squad->ageClass))
                        ->unique()
                        ->join(', '),
                    $employee->user?->roles->pluck('name')->join(', '),
                    $employee->phone,
                    $employee->address,
                    $employee->birth_date?->format('Y-m-d'),
                    $employee->birth_place,
                    StudentValueLabel::gender($employee->gender),
                    StudentValueLabel::religion($employee->religion),
                    $employee->join_date?->format('Y-m-d'),
                    StudentValueLabel::employmentStatus($employee->employment_status),
                    EmailNormalizer::normalize($employee->user?->email),
                ];
            });
    }

    public function headings(): array
    {
        return ['Nama lengkap', 'Nomor pegawai', 'NIK', 'No. KTP', 'No. KTA', 'Lisensi', 'Kode tim diajar', 'Nama tim diajar', 'Kelompok usia tim diajar', 'Peran', 'Telepon', 'Alamat', 'Tanggal lahir', 'Tempat lahir', 'Jenis kelamin', 'Agama', 'Tanggal bergabung', 'Status kepegawaian', 'Email akun'];
    }
}
