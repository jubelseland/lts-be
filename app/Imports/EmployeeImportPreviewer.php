<?php

namespace App\Imports;

use App\Imports\Concerns\ChecksPhoneRegistry;
use App\Imports\Contracts\PreviewableImport;
use App\Models\Role;
use App\Models\Squad;
use App\Models\User;
use App\Support\StudentValueLabel;
use Illuminate\Support\Str;

class EmployeeImportPreviewer extends AbstractImportPreviewer
{
    use ChecksPhoneRegistry;

    protected function makeImport(User $actor): PreviewableImport
    {
        return new EmployeeImport($actor);
    }

    protected function emptyFileMessage(): string
    {
        return 'File tidak berisi data Official pada sheet pertama.';
    }

    protected function evaluateRows(User $actor, array $rows, array $fieldErrorsByRow): array
    {
        $roleCodes = Role::query()->where('tenant_id', $actor->tenant_id)->pluck('code')->flip();
        $squadCodes = Squad::query()->where('tenant_id', $actor->tenant_id)->pluck('code')->flip();
        $canCreateRoles = $actor->hasRole('admin') || $actor->hasPermission('role.create');
        $phoneErrors = $this->phoneRegistryErrors($rows, 'telepon', 'employees');
        $evaluated = [];

        foreach ($rows as $index => $row) {
            $errors = $this->flattenErrors($fieldErrorsByRow[$index] ?? []);
            $roleName = trim((string) ($row['peran'] ?? ''));
            $roleCode = Str::slug($roleName, '_');
            $squadCode = trim((string) ($row['kode_tim'] ?? ''));

            if ($roleName !== '' && ($roleCode === '' || $roleCode === 'siswa')) {
                $errors[] = 'Nama role Official tidak valid.';
            }

            if ($roleName !== '' && $roleCode !== '' && $roleCode !== 'siswa' && ! $roleCodes->has($roleCode) && ! $canCreateRoles) {
                $errors[] = 'Anda tidak memiliki izin membuat role baru.';
            }

            if ($squadCode !== '') {
                if ($roleCode !== 'pelatih') {
                    $errors[] = 'Kode tim hanya dapat diisi untuk role Pelatih.';
                }

                if (str_contains($squadCode, ',')) {
                    $errors[] = 'Satu pelatih hanya dapat dihubungkan ke satu kode tim aktif.';
                }

                if (! $squadCodes->has($squadCode)) {
                    $errors[] = "Kode tim {$squadCode} tidak ditemukan pada Akademi ini.";
                }
            }

            $evaluated[$index] = [
                'name' => $row['nama_lengkap'] ?? null,
                'role' => $row['peran'] ?? null,
                'squad_code' => $row['kode_tim'] ?? null,
                'nik' => $row['nik'] ?? null,
                'ktp_number' => $row['no_ktp'] ?? null,
                'kta_number' => $row['no_kta'] ?? null,
                'license_number' => $row['lisensi'] ?? null,
                'phone' => $row['telepon'] ?? null,
                'address' => $row['alamat'] ?? null,
                'birth_date' => $row['tanggal_lahir'] ?? null,
                'birth_place' => $row['tempat_lahir'] ?? null,
                'gender' => StudentValueLabel::gender($row['jenis_kelamin'] ?? null),
                'religion' => StudentValueLabel::religion($row['agama'] ?? null),
                'join_date' => $row['tanggal_bergabung'] ?? null,
                'employment_status' => StudentValueLabel::employmentStatus($row['status_kepegawaian'] ?? 'active'),
                'email' => $row['email_akun'] ?? null,
                'password' => $row['password_akun'] ?? null,
                'errors' => [...$errors, ...($phoneErrors[$index] ?? [])],
            ];
        }

        return $evaluated;
    }
}
