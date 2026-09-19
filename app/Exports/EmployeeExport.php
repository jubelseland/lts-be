<?php

namespace App\Exports;

use App\Models\Employee;
use App\Models\User;
use App\Support\EmailNormalizer;
use App\Support\StudentValueLabel;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

final class EmployeeExport extends SafeExcelValueBinder implements FromCollection, ShouldAutoSize, WithHeadings
{
    public function __construct(private readonly User $actor) {}

    /** @return Collection<int, array<int, mixed>> */
    public function collection(): Collection
    {
        return Employee::query()
            ->where('tenant_id', $this->actor->tenant_id)
            ->with(['user.roles', 'coachProfile.squads'])
            ->get()
            ->map(fn (Employee $employee): array => [
                $employee->full_name,
                $employee->employee_number,
                $employee->nik,
                $employee->ktp_number,
                $employee->kta_number,
                $employee->coachProfile?->license_number,
                $employee->coachProfile?->squads->pluck('code')->join(', '),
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
            ]);
    }

    public function headings(): array
    {
        return ['Nama lengkap', 'Nomor pegawai', 'NIK', 'No. KTP', 'No. KTA', 'Lisensi', 'Kode tim diajar', 'Peran', 'Telepon', 'Alamat', 'Tanggal lahir', 'Tempat lahir', 'Jenis kelamin', 'Agama', 'Tanggal bergabung', 'Status kepegawaian', 'Email akun'];
    }
}
