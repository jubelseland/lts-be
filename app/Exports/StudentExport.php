<?php

namespace App\Exports;

use App\Exports\Concerns\HasProfessionalExcelPresentation;
use App\Filament\App\Resources\Students\StudentResource;
use App\Models\Student;
use App\Models\User;
use App\Support\EmailNormalizer;
use App\Support\StudentValueLabel;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;

final class StudentExport extends SafeExcelValueBinder implements FromCollection, WithHeadings, WithStyles
{
    use HasProfessionalExcelPresentation;

    /** @param array<string, mixed> $filters */
    public function __construct(
        private readonly User $actor,
        private readonly array $filters = [],
    ) {}

    /** @return Collection<int, array<int, mixed>> */
    public function collection(): Collection
    {
        $query = StudentResource::getEloquentQuery()
            ->select([
                'id',
                'tenant_id',
                'user_id',
                'student_code',
                'name',
                'birth_date',
                'birth_place',
                'religion',
                'nik',
                'nisn',
                'origin_school',
                'gender',
                'address',
                'phone',
                'join_date',
                'registration_status',
                'player_status',
            ])
            ->with('user:id,tenant_id,username,email');

        StudentResource::applyAgeGroupFilter($query, data_get($this->filters, 'age_group.value'));
        StudentResource::applySquadFilter($query, data_get($this->filters, 'squad_id.value'));

        if (is_array($this->filters['date_range'] ?? null)) {
            StudentResource::applyDateRangeFilter($query, $this->filters['date_range']);
        }

        $registrationStatus = data_get($this->filters, 'registration_status.value');
        if (is_string($registrationStatus) && in_array($registrationStatus, ['submitted', 'under_review', 'accepted', 'rejected', 'waitlisted'], true)) {
            $query->where('registration_status', $registrationStatus);
        }

        $playerStatus = data_get($this->filters, 'player_status.value');
        if (is_string($playerStatus) && in_array($playerStatus, ['pending', 'active', 'inactive', 'alumni'], true)) {
            $query->where('player_status', $playerStatus);
        }

        return $query->get()
            ->map(fn (Student $student): array => [
                $student->student_code,
                $student->name,
                $student->birth_date?->format('Y-m-d'),
                $student->birth_place,
                StudentValueLabel::religion($student->religion),
                $student->nik,
                $student->nisn,
                $student->origin_school,
                StudentValueLabel::gender($student->gender),
                $student->address,
                $student->phone,
                $student->join_date?->format('Y-m-d'),
                StudentValueLabel::registrationStatus($student->registration_status),
                StudentValueLabel::playerStatus($student->player_status),
                $student->user?->username,
                EmailNormalizer::normalize($student->user?->email),
            ]);
    }

    public function headings(): array
    {
        return ['Kode siswa', 'Nama lengkap', 'Tanggal lahir', 'Tempat lahir', 'Agama', 'NIK', 'NIS/NISN', 'Sekolah asal', 'Jenis kelamin', 'Alamat', 'No. telepon', 'Tanggal bergabung', 'Status pendaftaran', 'Status pemain', 'Username', 'Email akun'];
    }
}
