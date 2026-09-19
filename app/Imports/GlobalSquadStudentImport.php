<?php

namespace App\Imports;

use App\Models\Squad;
use App\Models\Student;
use App\Models\User;
use App\Services\SquadMembershipService;
use App\Support\TenantTimezone;
use Illuminate\Database\Eloquent\Builder;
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

            if ($student->birth_date?->age !== $squad->ageClass?->age) {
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
            'nisn_siswa' => ['nullable', 'string', 'max:32', 'required_without:email_akun'],
            'email_akun' => ['nullable', 'email', 'max:255', 'required_without:nisn_siswa'],
            'tanggal_mulai' => ['nullable', 'date'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function customValidationMessages(): array
    {
        return [
            '*.kode_tim.required' => 'Kode Tim wajib diisi.',
            '*.nisn_siswa.required_without' => 'Isi salah satu identitas siswa: NISN atau email akun.',
            '*.email_akun.required_without' => 'Isi salah satu identitas siswa: NISN atau email akun.',
            '*.email_akun.email' => 'Email akun harus berupa email yang valid.',
            '*.tanggal_mulai.date' => 'Tanggal mulai harus berformat tanggal yang valid.',
        ];
    }

    /** @param array<string, mixed> $data */
    public function prepareForValidation(array $data, int $index): array
    {
        $data['kode_tim'] = $this->normalizeString($data['kode_tim'] ?? null);
        $data['nisn_siswa'] = $this->normalizeString($data['nisn_siswa'] ?? null);
        $data['email_akun'] = ($email = $this->normalizeString($data['email_akun'] ?? null)) === null
            ? null
            : mb_strtolower($email);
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
        $nisn = $row['nisn_siswa'] ?? null;
        $email = $row['email_akun'] ?? null;
        $nisnStudents = $nisn === null ? collect() : Student::query()
            ->where('tenant_id', $this->actor->tenant_id)
            ->where('nisn', $nisn)
            ->get();
        $emailStudents = $email === null ? collect() : Student::query()
            ->where('tenant_id', $this->actor->tenant_id)
            ->whereHas('user', fn (Builder $query): Builder => $query->whereRaw('LOWER(email) = ?', [$email]))
            ->get();

        if ($nisn !== null && $nisnStudents->count() !== 1) {
            $errors[] = $nisnStudents->isEmpty()
                ? "Baris {$rowNumber}: siswa dengan NISN '{$nisn}' tidak ditemukan."
                : "Baris {$rowNumber}: NISN '{$nisn}' tidak unik.";

            return null;
        }

        if ($email !== null && $emailStudents->count() !== 1) {
            $errors[] = $emailStudents->isEmpty()
                ? "Baris {$rowNumber}: siswa dengan email akun '{$email}' tidak ditemukan."
                : "Baris {$rowNumber}: email akun '{$email}' tidak unik.";

            return null;
        }

        $nisnStudent = $nisnStudents->first();
        $emailStudent = $emailStudents->first();

        if ($nisnStudent !== null && $emailStudent !== null && (string) $nisnStudent->getKey() !== (string) $emailStudent->getKey()) {
            $errors[] = "Baris {$rowNumber}: NISN dan email akun tidak merujuk siswa yang sama.";

            return null;
        }

        return $nisnStudent ?? $emailStudent;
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
