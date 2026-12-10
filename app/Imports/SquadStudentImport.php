<?php

namespace App\Imports;

use App\Models\Squad;
use App\Models\Student;
use App\Models\User;
use App\Services\SquadMembershipService;
use App\Support\StudentAge;
use App\Support\TenantTimezone;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithValidation;
use PhpOffice\PhpSpreadsheet\Shared\Date;

final class SquadStudentImport implements SkipsEmptyRows, ToCollection, WithHeadingRow, WithMultipleSheets, WithValidation
{
    private int $importedRows = 0;

    public function __construct(
        private readonly User $actor,
        private readonly Squad $squad,
    ) {}

    /** @param Collection<int, array<string, mixed>> $rows */
    public function collection(Collection $rows): void
    {
        $this->squad->loadMissing('ageClass');
        $memberships = [];
        $errors = [];

        foreach ($rows as $index => $row) {
            $rowNumber = ((int) $index) + 2;
            $student = $this->findStudent($row, $errors, $rowNumber);

            if ($student === null) {
                continue;
            }

            if (StudentAge::fromBirthDate($student->birth_date) !== $this->squad->ageClass?->age) {
                $errors[] = "Baris {$rowNumber}: usia siswa tidak sesuai dengan kelompok usia Tim {$this->squad->name}.";

                continue;
            }

            if (isset($memberships[$student->getKey()])) {
                $errors[] = "Baris {$rowNumber}: siswa yang sama tercantum lebih dari satu kali.";

                continue;
            }

            if ($student->squadMemberships()->where('status', 'active')->exists()) {
                $errors[] = "Baris {$rowNumber}: siswa '{$student->name}' sudah memiliki Tim aktif.";

                continue;
            }

            $memberships[$student->getKey()] = [
                'student' => $student,
                'attributes' => [
                    'starts_at' => $row['tanggal_mulai'] ?? TenantTimezone::todayForUser($this->actor)->toDateString(),
                    'notes' => $row['catatan'] ?? null,
                ],
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['file' => $errors]);
        }

        $service = app(SquadMembershipService::class);

        DB::transaction(function () use ($memberships, $service): void {
            foreach ($memberships as $membership) {
                $service->assign($this->actor, $membership['student'], $this->squad, $membership['attributes']);
            }
        });

        $this->importedRows = count($memberships);
    }

    /** @return array<int, object> */
    public function sheets(): array
    {
        $import = $this;

        return [0 => new class($import) implements SkipsEmptyRows, ToCollection, WithHeadingRow, WithValidation
        {
            public function __construct(private readonly SquadStudentImport $import) {}

            /** @param Collection<int, array<string, mixed>> $rows */
            public function collection(Collection $rows): void
            {
                $this->import->collection($rows);
            }

            /** @return array<string, array<int, mixed>> */
            public function rules(): array
            {
                return $this->import->rules();
            }

            /** @param array<string, mixed> $data */
            public function prepareForValidation(array $data, int $index): array
            {
                return $this->import->prepareForValidation($data, $index);
            }

            /** @return array<string, string> */
            public function customValidationMessages(): array
            {
                return $this->import->customValidationMessages();
            }
        }];
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'nisn_siswa' => ['nullable', 'string', 'max:32', 'required_without_all:nik_siswa,nama_lengkap_siswa'],
            'nik_siswa' => ['nullable', 'string', 'max:32', 'required_without_all:nisn_siswa,nama_lengkap_siswa'],
            'nama_lengkap_siswa' => ['nullable', 'string', 'max:150', 'required_without_all:nisn_siswa,nik_siswa'],
            'tanggal_mulai' => ['nullable', 'date'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function customValidationMessages(): array
    {
        return [
            '*.nisn_siswa.required_without_all' => 'Isi salah satu identitas siswa: NISN, NIK, atau nama lengkap siswa.',
            '*.nik_siswa.required_without_all' => 'Isi salah satu identitas siswa: NISN, NIK, atau nama lengkap siswa.',
            '*.nama_lengkap_siswa.required_without_all' => 'Isi salah satu identitas siswa: NISN, NIK, atau nama lengkap siswa.',
            '*.tanggal_mulai.date' => 'Tanggal mulai harus berformat tanggal yang valid.',
        ];
    }

    /** @param array<string, mixed> $data */
    public function prepareForValidation(array $data, int $index): array
    {
        $data['nisn_siswa'] = $this->normalizeString($data['nisn_siswa'] ?? null);
        $data['nik_siswa'] = $this->normalizeString($data['nik_siswa'] ?? null);
        $data['nama_lengkap_siswa'] = $this->normalizeString($data['nama_lengkap_siswa'] ?? null);
        $data['tanggal_mulai'] = $this->normalizeDate($data['tanggal_mulai'] ?? null);
        $data['catatan'] = $this->normalizeString($data['catatan'] ?? null);

        return $data;
    }

    public function importedRows(): int
    {
        return $this->importedRows;
    }

    /** @param Collection<string, mixed> $row */
    private function findStudent(Collection $row, array &$errors, int $rowNumber): ?Student
    {
        $identifiers = array_filter([
            'nisn' => $row['nisn_siswa'] ?? null,
            'nik' => $row['nik_siswa'] ?? null,
            'name' => $row['nama_lengkap_siswa'] ?? null,
        ], filled(...));
        $matches = collect();

        foreach ($identifiers as $field => $value) {
            $currentMatches = Student::query()
                ->where('tenant_id', $this->actor->tenant_id)
                ->where($field, $value)
                ->get();

            if ($currentMatches->count() !== 1) {
                $errors[] = "Baris {$rowNumber}: siswa dengan {$field} '{$value}' tidak ditemukan secara unik.";

                return null;
            }

            $matches = $matches->merge($currentMatches);
        }

        $student = $matches->unique('id')->values();

        if ($student->count() !== 1) {
            $errors[] = "Baris {$rowNumber}: NISN, NIK, dan nama tidak merujuk siswa yang sama.";

            return null;
        }

        return $student->first();
    }

    private function normalizeDate(mixed $value): mixed
    {
        if (is_numeric($value)) {
            return Date::excelToDateTimeObject((float) $value)->format('Y-m-d');
        }

        return $value;
    }

    private function normalizeString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value !== '' ? $value : null;
    }
}
