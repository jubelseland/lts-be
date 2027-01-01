<?php

namespace App\Imports;

use App\Actions\Student\CreateStudentWithAccount;
use App\Imports\Contracts\PreviewableImport;
use App\Models\Student;
use App\Models\User;
use App\Support\EmailNormalizer;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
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

final class StudentImport implements PreviewableImport, SkipsEmptyRows, ToCollection, WithHeadingRow, WithMultipleSheets, WithValidation
{
    private int $importedRows = 0;

    public function __construct(private readonly User $actor) {}

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    public function collection(Collection $rows): void
    {
        $action = app(CreateStudentWithAccount::class);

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
        $action = app(CreateStudentWithAccount::class);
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
                    'message' => collect($exception->errors())->flatten()->first() ?? 'Data siswa tidak dapat disimpan.',
                ];
            } catch (Throwable $exception) {
                Log::error('Student import row failed.', ['row_number' => $index + 2, 'exception' => $exception]);

                $failures[] = [
                    'index' => $index,
                    'row_number' => $index + 2,
                    'message' => 'Data siswa tidak dapat disimpan. Silakan coba lagi.',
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
            public function __construct(private readonly StudentImport $import) {}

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

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'nama_lengkap' => ['required', 'string', 'max:150'],
            'tanggal_lahir' => ['required', 'date_format:Y-m-d'],
            'tempat_lahir' => ['nullable', 'string', 'max:150'],
            'agama' => ['nullable', 'string', 'max:50'],
            'nik' => [
                'nullable',
                'string',
                'max:32',
                'distinct',
                Rule::unique('students', 'nik')->where(fn (QueryBuilder $query): QueryBuilder => $query->where('tenant_id', $this->actor->tenant_id)),
            ],
            'nis_nisn' => [
                'required',
                'string',
                'max:32',
                'regex:' . Student::NIS_NISN_PATTERN,
                'distinct',
                Rule::unique('students', 'nisn')->where(fn (QueryBuilder $query): QueryBuilder => $query->where('tenant_id', $this->actor->tenant_id)),
            ],
            'sekolah_asal' => ['required', 'string', 'min:3', 'max:150'],
            'jenis_kelamin' => ['nullable', Rule::in(['male', 'female'])],
            'alamat' => ['nullable', 'string'],
            'no_telp' => ['required', 'string', 'max:30'],
            'tanggal_bergabung' => ['nullable', 'date_format:Y-m-d'],
            'email_akun' => [
                'nullable',
                'email',
                'max:150',
                'distinct',
                Rule::unique('users', 'email')->where(fn (QueryBuilder $query): QueryBuilder => $query->where('tenant_id', $this->actor->tenant_id)),
            ],
        ];
    }

    /** @return array<string, string> */
    public function customValidationMessages(): array
    {
        return [
            '*.nama_lengkap.required' => 'Nama lengkap siswa wajib diisi.',
            '*.tanggal_lahir.required' => 'Tanggal lahir siswa wajib diisi.',
            '*.no_telp.required' => 'Nomor telepon siswa wajib diisi.',
            '*.tanggal_lahir.date_format' => 'Tanggal lahir harus berupa tanggal Excel atau format YYYY-MM-DD. Jangan gunakan format tanggal teks lain yang ambigu.',
            '*.tanggal_bergabung.date_format' => 'Tanggal bergabung harus berupa tanggal Excel atau format YYYY-MM-DD.',
            '*.nik.unique' => 'NIK sudah digunakan oleh siswa lain.',
            '*.nik.distinct' => 'NIK tidak boleh sama di antara baris import.',
            '*.nis_nisn.required' => 'NIS/NISN siswa wajib diisi.',
            '*.nis_nisn.max' => 'NIS/NISN maksimal 32 karakter.',
            '*.nis_nisn.regex' => 'NIS/NISN hanya boleh berisi angka, boleh dipisah titik, garis miring, atau tanda hubung.',
            '*.nis_nisn.unique' => 'NIS/NISN sudah digunakan oleh siswa lain.',
            '*.nis_nisn.distinct' => 'NIS/NISN tidak boleh sama di antara baris import.',
            '*.sekolah_asal.required' => 'Nama sekolah asal siswa wajib diisi.',
            '*.sekolah_asal.min' => 'Nama sekolah asal minimal 3 karakter.',
            '*.sekolah_asal.max' => 'Nama sekolah asal maksimal 150 karakter.',
            '*.email_akun.email' => 'Email akun siswa harus berupa email yang valid.',
            '*.email_akun.unique' => 'Email akun siswa sudah digunakan.',
            '*.email_akun.distinct' => 'Email akun siswa tidak boleh sama di antara baris import.',
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function prepareForValidation(array $data, int $index): array
    {
        $data['tanggal_lahir'] = $this->normalizeDate($data['tanggal_lahir'] ?? null);
        $data['tempat_lahir'] = $this->normalizeString($data['tempat_lahir'] ?? null);
        $data['agama'] = $this->normalizeString($data['agama'] ?? null);
        $data['tanggal_bergabung'] = $this->normalizeDate($data['tanggal_bergabung'] ?? null);
        $data['nik'] = $this->normalizeString($data['nik'] ?? null);
        $data['nis_nisn'] = $this->normalizeNisNisn($data['nis_nisn'] ?? $data['nisn'] ?? null);
        $data['sekolah_asal'] = $this->normalizeString(preg_replace('/\s+/', ' ', (string) ($data['sekolah_asal'] ?? '')));
        $data['no_telp'] = $this->normalizeString($data['no_telp'] ?? null);
        $data['email_akun'] = EmailNormalizer::normalize($data['email_akun'] ?? null);
        $data['jenis_kelamin'] = $this->normalizeGender($data['jenis_kelamin'] ?? null);
        $data['status_pendaftaran'] = $this->normalizeValue($data['status_pendaftaran'] ?? 'submitted', [
            'draft' => 'draft',
            'diajukan' => 'submitted',
            'submitted' => 'submitted',
            'sedang ditinjau' => 'under_review',
            'under review' => 'under_review',
            'under_review' => 'under_review',
            'diterima' => 'accepted',
            'accepted' => 'accepted',
            'ditolak' => 'rejected',
            'rejected' => 'rejected',
            'daftar tunggu' => 'waitlisted',
            'waitlisted' => 'waitlisted',
        ]);
        $data['status_pemain'] = $this->normalizeValue($data['status_pemain'] ?? 'pending', [
            'menunggu' => 'pending',
            'pending' => 'pending',
            'aktif' => 'active',
            'active' => 'active',
            'tidak aktif' => 'inactive',
            'inactive' => 'inactive',
            'alumni' => 'alumni',
        ]);

        return $data;
    }

    public function importedRows(): int
    {
        return $this->importedRows;
    }

    public static function defaultPasswordFromBirthDate(string $birthDate): string
    {
        return Carbon::parse($birthDate)->format('dmy');
    }

    /**
     * @param  Collection<string, mixed>|array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function attributesFromRow(Collection | array $row): array
    {
        return [
            'name' => $row['nama_lengkap'],
            'birth_date' => $row['tanggal_lahir'],
            'birth_place' => $row['tempat_lahir'] ?? null,
            'religion' => $this->normalizeReligion($row['agama'] ?? null),
            'nik' => $row['nik'] ?? null,
            'nisn' => $row['nis_nisn'] ?? null,
            'origin_school' => $row['sekolah_asal'] ?? null,
            'gender' => $row['jenis_kelamin'] ?? null,
            'address' => $row['alamat'] ?? null,
            'phone' => $row['no_telp'] ?? null,
            'join_date' => $row['tanggal_bergabung'] ?? null,
            'registration_status' => 'accepted',
            'player_status' => 'active',
            'account_mode' => 'create',
            'account_email' => $row['email_akun'] ?? null,
            'account_password' => self::defaultPasswordFromBirthDate((string) $row['tanggal_lahir']),
        ];
    }

    private function normalizeDate(mixed $value): mixed
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (is_int($value) || is_float($value)) {
            return Date::excelToDateTimeObject((float) $value)->format('Y-m-d');
        }

        if (! is_string($value)) {
            return $value;
        }

        $value = trim($value);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return $value;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = DateTimeImmutable::getLastErrors();

        if ($date === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            return $value;
        }

        return $date->format('Y-m-d');
    }

    private function normalizeString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value !== '' ? $value : null;
    }

    /**
     * Keeps the number as typed; spaces are dropped, like on the public registration form.
     */
    private function normalizeNisNisn(mixed $value): ?string
    {
        if (is_float($value) && floor($value) === $value) {
            $value = number_format($value, 0, '', '');
        }

        return $this->normalizeString(preg_replace('/\s+/', '', (string) ($value ?? '')));
    }

    private function normalizeGender(mixed $value): ?string
    {
        $normalized = Str::lower(trim((string) $value));

        return match ($normalized) {
            'laki-laki', 'laki laki', 'male', 'm' => 'male',
            'perempuan', 'female', 'f' => 'female',
            '' => null,
            default => $normalized,
        };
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

    /**
     * @param  array<string, string>  $values
     */
    private function normalizeValue(mixed $value, array $values): ?string
    {
        $normalized = Str::lower(trim((string) $value));

        return $values[$normalized] ?? ($normalized !== '' ? $normalized : null);
    }
}
