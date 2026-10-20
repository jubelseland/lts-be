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

final class GlobalSquadStudentImport implements SkipsEmptyRows, ToCollection, WithHeadingRow, WithMultipleSheets, WithValidation
{
    private int $importedRows = 0;

    public function __construct(private readonly User $actor) {}

    /** @param Collection<int, array<string, mixed>> $rows */
    public function collection(Collection $rows): void
    {
        $codes = $rows
            ->map(fn (Collection $row): ?string => $this->normalizeString($row['kode_tim'] ?? null))
            ->filter()
            ->map(fn (string $code): string => mb_strtolower($code))
            ->unique()
            ->values();
        $squads = Squad::query()
            ->where('tenant_id', $this->actor->tenant_id)
            ->where('is_active', true)
            ->whereIn('code', $codes->all())
            ->with('ageClass')
            ->get()
            ->keyBy(fn (Squad $squad): string => mb_strtolower((string) $squad->code));
        $memberships = [];
        $errors = [];

        foreach ($rows as $index => $row) {
            $rowNumber = ((int) $index) + 2;
            $code = mb_strtolower((string) ($this->normalizeString($row['kode_tim'] ?? null) ?? ''));
            $squad = $squads->get($code);

            if (! $squad instanceof Squad) {
                $errors[] = "Baris {$rowNumber}: kode Tim '{$code}' tidak ditemukan atau tidak aktif pada SSB ini.";

                continue;
            }

            $student = $this->findStudent($row, $errors, $rowNumber);

            if ($student === null) {
                continue;
            }

            if (StudentAge::fromBirthDate($student->birth_date) !== $squad->ageClass?->age) {
                $errors[] = "Baris {$rowNumber}: usia siswa tidak sesuai dengan kelompok usia Tim {$squad->name}.";

                continue;
            }

            if ($student->squadMemberships()->where('status', 'active')->exists()) {
                $errors[] = "Baris {$rowNumber}: siswa '{$student->name}' sudah memiliki Tim aktif.";

                continue;
            }

            if (isset($memberships[$student->getKey()])) {
                $errors[] = "Baris {$rowNumber}: siswa yang sama hanya boleh tercantum satu kali dalam satu file import.";

                continue;
            }

            $memberships[$student->getKey()] = [
                'student' => $student,
                'squad' => $squad,
                'attributes' => [
                    'starts_at' => $row['tanggal_mulai'] ?? TenantTimezone::todayForUser($this->actor)->toDateString(),
                    'notes' => $row['catatan'] ?? null,
                ],
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['file' => $errors]);
        }

        DB::transaction(function () use ($memberships): void {
            $service = app(SquadMembershipService::class);

            foreach ($memberships as $membership) {
                $service->assign($this->actor, $membership['student'], $membership['squad'], $membership['attributes']);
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
            public function __construct(private readonly GlobalSquadStudentImport $import) {}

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
            'kode_tim' => ['required', 'string', 'max:50'],
            'kode_siswa' => ['required', 'string', 'regex:/^\d{6}$/'],
            'tanggal_mulai' => ['nullable', 'date'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function customValidationMessages(): array
    {
        return [
            '*.kode_tim.required' => 'Kode Tim wajib diisi.',
            '*.kode_siswa.required' => 'Kode siswa wajib diisi.',
            '*.kode_siswa.regex' => 'Kode siswa harus terdiri dari 6 angka.',
            '*.tanggal_mulai.date' => 'Tanggal mulai harus berformat tanggal yang valid.',
        ];
    }

    /** @param array<string, mixed> $data */
    public function prepareForValidation(array $data, int $index): array
    {
        $data['kode_tim'] = $this->normalizeString($data['kode_tim'] ?? null);
        $data['kode_siswa'] = $this->normalizeString($data['kode_siswa'] ?? null);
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
        $studentCode = $row['kode_siswa'] ?? null;
        $student = Student::query()
            ->where('tenant_id', $this->actor->tenant_id)
            ->where('student_code', $studentCode)
            ->first();

        if (! $student instanceof Student) {
            $errors[] = "Baris {$rowNumber}: siswa dengan kode '{$studentCode}' tidak ditemukan pada Akademi ini.";
        }

        return $student;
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
