<?php

namespace App\Actions\Student;

use App\Exceptions\ApiException;
use App\Models\Student;
use App\Models\StudentDocument;
use App\Models\Tenant;
use App\Support\DocumentStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

final class RegisterStudent
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __invoke(Tenant $tenant, array $data): Student
    {
        return DB::transaction(function () use ($tenant, $data): Student {
            $this->ensureUniqueIdentifiers($tenant, $data);

            $student = Student::query()->create([
                'tenant_id' => $tenant->id,
                'user_id' => null,
                'nik' => $data['nik'] ?? null,
                'nationality' => $data['nationality'] ?? Student::NATIONALITY_WNI,
                'nisn' => $data['nisn'] ?? null,
                'name' => $data['name'],
                'birth_date' => $data['birth_date'],
                'birth_place' => $data['birth_place'] ?? null,
                'religion' => $data['religion'] ?? null,
                'gender' => $data['gender'],
                'address' => $data['address'],
                'phone' => $data['phone'] ?? null,
                'registration_status' => 'submitted',
                'registration_submitted_at' => now(),
                'player_status' => 'pending',
            ]);

            foreach ($data['guardians'] ?? [] as $guardian) {
                $student->guardians()->create(['tenant_id' => $tenant->id] + $guardian);
            }

            foreach ($data['documents'] ?? [] as $document) {
                /** @var UploadedFile $file */
                $file = $document['file'];
                $documentType = $document['document_type'] ?? null;

                if (! StudentDocument::isSupportedType($documentType, $student->nationality)) {
                    throw new ApiException('DOCUMENT_TYPE_INVALID', 'Jenis dokumen tidak tersedia', 422);
                }

                $path = DocumentStorage::store($file, 'students/documents');
                $student->documents()->create([
                    'tenant_id' => $tenant->id,
                    'document_type' => $documentType,
                    'file_path' => $path,
                    'original_name' => $file->getClientOriginalName(),
                    ...DocumentStorage::storedFileMetadata($file, $path),
                ]);
            }

            return $student->load('guardians', 'documents');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function ensureUniqueIdentifiers(Tenant $tenant, array $data): void
    {
        $identifiers = array_filter(
            [$data['nik'] ?? null, $data['nisn'] ?? null],
            static fn (?string $value): bool => $value !== null && $value !== '',
        );

        if ($identifiers === []) {
            return;
        }

        $query = Student::query()
            ->where('tenant_id', $tenant->id)
            ->where(function (Builder $query) use ($data): void {
                if (($data['nik'] ?? null) !== null) {
                    $query->where('nik', $data['nik']);
                }

                if (($data['nisn'] ?? null) !== null) {
                    $query->orWhere('nisn', $data['nisn']);
                }
            });

        if ($query->exists()) {
            throw new ApiException('DUPLICATE_STUDENT', 'Data siswa sudah terdaftar', 409);
        }
    }
}
