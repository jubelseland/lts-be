<?php

namespace App\Imports;

use App\Imports\Contracts\PreviewableImport;
use App\Models\Squad;
use App\Models\Student;
use App\Models\User;
use App\Services\SquadMembershipService;
use App\Support\StudentAge;
use App\Support\TenantTimezone;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithValidation;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Throwable;

final class GlobalSquadStudentImport implements PreviewableImport, SkipsEmptyRows, ToCollection, WithHeadingRow, WithMultipleSheets, WithValidation
{
    private int $importedRows = 0;

    public function __construct(private readonly User $actor) {}

    /** @param Collection<int, array<string, mixed>> $rows */
    public function collection(Collection $rows): void
    {
        $squads = $this->squadsFor($rows->all());
        $memberships = [];
        $errors = [];

        foreach ($rows as $index => $row) {
            $rowNumber = ((int) $index) + 2;
            $membership = $this->resolveMembership($row, $squads, $memberships);

            if (is_string($membership)) {
                $errors[] = "Baris {$rowNumber}: {$membership}";

                continue;
            }

            $memberships[$membership['student']->getKey()] = $membership;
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

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function importPreparedRows(array $rows): ImportResult
    {
        $service = app(SquadMembershipService::class);
        $squads = $this->squadsFor($rows);
        $memberships = [];
        $imported = 0;
        $failures = [];

        foreach ($rows as $index => $row) {
            $membership = $this->resolveMembership($row, $squads, $memberships);

            if (is_string($membership)) {
                $failures[] = ['index' => $index, 'row_number' => $index + 2, 'message' => $membership];

                continue;
            }

            try {
                DB::transaction(fn () => $service->assign($this->actor, $membership['student'], $membership['squad'], $membership['attributes']));
                $memberships[$membership['student']->getKey()] = $membership;
                $imported++;
            } catch (ValidationException $exception) {
                $failures[] = [
                    'index' => $index,
                    'row_number' => $index + 2,
                    'message' => collect($exception->errors())->flatten()->first() ?? 'Siswa tidak dapat dimasukkan ke Tim.',
                ];
            } catch (Throwable $exception) {
                Log::error('Global squad student import row failed.', ['row_number' => $index + 2, 'exception' => $exception]);

                $failures[] = [
                    'index' => $index,
                    'row_number' => $index + 2,
                    'message' => 'Siswa tidak dapat dimasukkan ke Tim. Silakan coba lagi.',
                ];
            }
        }

        $this->importedRows += $imported;

        return new ImportResult($imported, $failures);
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

    /**
     * @param  array<int, Collection<string, mixed>|array<string, mixed>>  $rows
     * @return Collection<string, Squad>
     */
    private function squadsFor(array $rows): Collection
    {
        $codes = collect($rows)
            ->map(fn (Collection | array $row): ?string => $this->normalizeString($row['kode_tim'] ?? null))
            ->filter()
            ->map(fn (string $code): string => mb_strtolower($code))
            ->unique()
            ->values();

        return Squad::query()
            ->where('tenant_id', $this->actor->tenant_id)
            ->where('is_active', true)
            ->whereIn('code', $codes->all())
            ->with('ageClass')
            ->get()
            ->keyBy(fn (Squad $squad): string => mb_strtolower((string) $squad->code));
    }

    /**
     * @param  Collection<string, mixed>|array<string, mixed>  $row
     * @param  Collection<string, Squad>  $squads
     * @param  array<string, array<string, mixed>>  $memberships  baris yang sudah diterima, kunci = id siswa
     * @return array{student: Student, squad: Squad, attributes: array<string, mixed>}|string pesan error bila baris tidak dapat diproses
     */
    private function resolveMembership(Collection | array $row, Collection $squads, array $memberships): array | string
    {
        $code = mb_strtolower((string) ($this->normalizeString($row['kode_tim'] ?? null) ?? ''));
        $squad = $squads->get($code);

        if (! $squad instanceof Squad) {
            return "kode Tim '{$code}' tidak ditemukan atau tidak aktif pada SSB ini.";
        }

        $studentCode = $row['kode_siswa'] ?? null;
        $student = Student::query()
            ->where('tenant_id', $this->actor->tenant_id)
            ->where('student_code', $studentCode)
            ->first();

        if (! $student instanceof Student) {
            return "siswa dengan kode '{$studentCode}' tidak ditemukan pada Akademi ini.";
        }

        if (StudentAge::fromBirthDate($student->birth_date) !== $squad->ageClass?->age) {
            return "usia siswa tidak sesuai dengan kelompok usia Tim {$squad->name}.";
        }

        if (isset($memberships[$student->getKey()])) {
            return 'siswa yang sama hanya boleh tercantum satu kali dalam satu file import.';
        }

        if ($student->squadMemberships()->where('status', 'active')->exists()) {
            return "siswa '{$student->name}' sudah memiliki Tim aktif.";
        }

        return [
            'student' => $student,
            'squad' => $squad,
            'attributes' => [
                'starts_at' => $row['tanggal_mulai'] ?? TenantTimezone::todayForUser($this->actor)->toDateString(),
                'notes' => $row['catatan'] ?? null,
            ],
        ];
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
