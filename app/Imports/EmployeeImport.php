<?php

namespace App\Imports;

use App\Actions\Employee\CreateEmployeeWithAccount;
use App\Imports\Contracts\PreviewableImport;
use App\Models\User;
use App\Support\EmailNormalizer;
use App\Support\StudentValueLabel;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithValidation;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Throwable;

final class EmployeeImport implements PreviewableImport, SkipsEmptyRows, ToCollection, WithHeadingRow, WithMultipleSheets, WithValidation
{
    private int $importedRows = 0;

    public function __construct(private readonly User $actor) {}

    /** @param Collection<int, array<string, mixed>> $rows */
    public function collection(Collection $rows): void
    {
        $action = app(CreateEmployeeWithAccount::class);

        DB::transaction(function () use ($action, $rows): void {
            foreach ($rows as $row) {
                $action($this->actor, $this->attributesFromRow($row));
                $this->importedRows++;
            }
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function importPreparedRows(array $rows): ImportResult
    {
        $action = app(CreateEmployeeWithAccount::class);
        $imported = 0;
        $failures = [];

        foreach ($rows as $index => $row) {
            try {
                DB::transaction(fn () => $action($this->actor, $this->attributesFromRow($row)));
                $imported++;
            } catch (ValidationException $exception) {
                $failures[] = [
                    'index' => $index,
                    'row_number' => $index + 2,
                    'message' => collect($exception->errors())->flatten()->first() ?? 'Data Official tidak dapat disimpan.',
                ];
            } catch (Throwable $exception) {
                Log::error('Employee import row failed.', ['row_number' => $index + 2, 'exception' => $exception]);

                $failures[] = [
                    'index' => $index,
                    'row_number' => $index + 2,
                    'message' => 'Data Official tidak dapat disimpan. Silakan coba lagi.',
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
            public function __construct(private readonly EmployeeImport $import) {}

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
            'nama_lengkap' => ['required', 'string', 'max:150'],
            'nomor_employee' => ['nullable', 'string', 'max:50'],
            'peran' => ['required', 'string', 'max:150'],
            'nik' => ['nullable', 'string', 'max:32'],
            'no_ktp' => ['nullable', 'string', 'max:32'],
            'no_kta' => ['nullable', 'string', 'max:32'],
            'lisensi' => ['nullable', 'string', 'max:100'],
            'kode_tim' => ['nullable', 'string', 'max:50'],
            'telepon' => ['nullable', 'string', 'max:30'],
            'alamat' => ['nullable', 'string'],
            'tanggal_lahir' => ['nullable', 'date'],
            'tempat_lahir' => ['nullable', 'string', 'max:150'],
            'jenis_kelamin' => ['nullable', Rule::in(array_keys(StudentValueLabel::genderOptions()))],
            'agama' => ['nullable', Rule::in(['islam', 'kristen', 'katolik', 'hindu', 'buddha', 'konghucu', 'lainnya'])],
            'tanggal_bergabung' => ['nullable', 'date'],
            'status_kepegawaian' => [Rule::in(['active', 'inactive'])],
            'tindakan_akun' => ['required', Rule::in(['create'])],
            'email_akun' => [
                'required',
                'email',
                'max:150',
                'distinct',
                Rule::unique('users', 'email')->where(fn (QueryBuilder $query): QueryBuilder => $query->where('tenant_id', $this->actor->tenant_id)),
            ],
            'password_akun' => ['required', 'string', 'min:8', 'max:150'],
        ];
    }

    /** @return array<string, string> */
    public function customValidationMessages(): array
    {
        return [
            '*.nama_lengkap.required' => 'Nama lengkap employee wajib diisi.',
            '*.peran.required' => 'Peran employee wajib diisi.',
            '*.email_akun.required' => 'Email akun employee wajib diisi.',
            '*.email_akun.email' => 'Email akun employee harus berupa email yang valid.',
            '*.email_akun.unique' => 'Email akun employee sudah digunakan.',
            '*.email_akun.distinct' => 'Email akun employee tidak boleh sama di antara baris import.',
            '*.password_akun.required' => 'Password akun employee wajib diisi.',
            '*.password_akun.min' => 'Password akun employee minimal 8 karakter.',
            '*.tindakan_akun.required' => 'Tindakan akun wajib diisi.',
        ];
    }

    /** @param array<string, mixed> $data */
    public function prepareForValidation(array $data, int $index): array
    {
        $data['nomor_employee'] = $this->normalizeString($data['nomor_employee'] ?? null);
        $data['nik'] = $this->normalizeString($data['nik'] ?? null);
        $data['no_ktp'] = $this->normalizeString($data['no_ktp'] ?? null);
        $data['no_kta'] = $this->normalizeString($data['no_kta'] ?? null);
        $data['lisensi'] = $this->normalizeString($data['lisensi'] ?? null);
        $data['kode_tim'] = $this->normalizeString($data['kode_tim'] ?? null);
        $data['telepon'] = $this->normalizeString($data['telepon'] ?? null);
        $data['email_akun'] = EmailNormalizer::normalize($data['email_akun'] ?? null);
        $data['password_akun'] = $this->normalizeString($data['password_akun'] ?? null);
        $data['tanggal_lahir'] = $this->normalizeDate($data['tanggal_lahir'] ?? null);
        $data['tempat_lahir'] = $this->normalizeString($data['tempat_lahir'] ?? null);
        $data['jenis_kelamin'] = $this->normalizeGender($data['jenis_kelamin'] ?? null);
        $data['agama'] = $this->normalizeReligion($data['agama'] ?? null);
        $data['tanggal_bergabung'] = $this->normalizeDate($data['tanggal_bergabung'] ?? null);
        $data['status_kepegawaian'] = $this->normalizeValue($data['status_kepegawaian'] ?? 'active', [
            'aktif' => 'active',
            'active' => 'active',
            'tidak aktif' => 'inactive',
            'inactive' => 'inactive',
        ]);
        $data['tindakan_akun'] = $this->normalizeValue($data['tindakan_akun'] ?? 'create', [
            'create' => 'create',
            'buat' => 'create',
        ]);

        return $data;
    }

    public function importedRows(): int
    {
        return $this->importedRows;
    }

    /**
     * @param  Collection<string, mixed>|array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function attributesFromRow(Collection | array $row): array
    {
        return [
            'full_name' => $row['nama_lengkap'],
            'role_name' => $row['peran'],
            'nik' => $row['nik'] ?? null,
            'ktp_number' => $row['no_ktp'] ?? null,
            'kta_number' => $row['no_kta'] ?? null,
            'license_number' => $row['lisensi'] ?? null,
            'squad_code' => $row['kode_tim'] ?? null,
            'phone' => $row['telepon'] ?? null,
            'address' => $row['alamat'] ?? null,
            'birth_date' => $row['tanggal_lahir'] ?? null,
            'birth_place' => $row['tempat_lahir'] ?? null,
            'gender' => $row['jenis_kelamin'] ?? null,
            'religion' => $row['agama'] ?? null,
            'join_date' => $row['tanggal_bergabung'] ?? null,
            'employment_status' => $row['status_kepegawaian'] ?? 'active',
            'account_mode' => 'create',
            'account_email' => $row['email_akun'] ?? null,
            'account_password' => $row['password_akun'] ?? null,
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

    private function normalizeGender(mixed $value): ?string
    {
        return StudentValueLabel::normalizeGender($value);
    }

    private function normalizeReligion(mixed $value): ?string
    {
        return $this->normalizeValue($value, [
            'islam' => 'islam',
            'kristen' => 'kristen',
            'katolik' => 'katolik',
            'hindu' => 'hindu',
            'buddha' => 'buddha',
            'konghucu' => 'konghucu',
            'lainnya' => 'lainnya',
        ]);
    }

    /** @param array<string, string> $values */
    private function normalizeValue(mixed $value, array $values): ?string
    {
        $normalized = Str::lower(trim((string) $value));

        return $values[$normalized] ?? ($normalized !== '' ? $normalized : null);
    }
}
