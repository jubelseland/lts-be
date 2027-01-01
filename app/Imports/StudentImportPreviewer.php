<?php

namespace App\Imports;

use App\Imports\Concerns\ChecksPhoneRegistry;
use App\Imports\Contracts\PreviewableImport;
use App\Models\User;

class StudentImportPreviewer extends AbstractImportPreviewer
{
    use ChecksPhoneRegistry;

    protected function makeImport(User $actor): PreviewableImport
    {
        return new StudentImport($actor);
    }

    protected function emptyFileMessage(): string
    {
        return 'File tidak berisi data siswa pada sheet pertama.';
    }

    protected function evaluateRows(User $actor, array $rows, array $fieldErrorsByRow): array
    {
        $phoneErrors = $this->phoneRegistryErrors($rows, 'no_telp', 'students');
        $evaluated = [];

        foreach ($rows as $index => $row) {
            $birthDate = $row['tanggal_lahir'] ?? null;
            $fieldErrors = $fieldErrorsByRow[$index] ?? [];
            $errors = [...$this->flattenErrors($fieldErrors), ...($phoneErrors[$index] ?? [])];

            $evaluated[$index] = [
                'name' => $row['nama_lengkap'] ?? null,
                'birth_date' => $birthDate,
                'birth_place' => $row['tempat_lahir'] ?? null,
                'religion' => $row['agama'] ?? null,
                'nik' => $row['nik'] ?? null,
                'nisn' => $row['nis_nisn'] ?? null,
                'origin_school' => $row['sekolah_asal'] ?? null,
                'gender' => $row['jenis_kelamin'] ?? null,
                'address' => $row['alamat'] ?? null,
                'phone' => $row['no_telp'] ?? null,
                'join_date' => $row['tanggal_bergabung'] ?? null,
                'email' => $row['email_akun'] ?? null,
                'password' => is_string($birthDate) && ! isset($fieldErrors['tanggal_lahir'])
                    ? StudentImport::defaultPasswordFromBirthDate($birthDate)
                    : null,
                'errors' => $errors,
            ];
        }

        return $evaluated;
    }
}
