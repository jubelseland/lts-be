<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Student;
use App\Models\StudentDocument;
use App\Models\User;
use App\Support\DocumentStorage;
use Illuminate\Http\UploadedFile;

final class StudentDocumentService
{
    /** @param array<string, mixed> $attributes */
    public function createForAdmin(User $user, Student $student, array $attributes): StudentDocument
    {
        $this->ensureAccess($user, $student);
        $this->ensureDocumentTypeAvailable($student, $attributes['document_type'] ?? null);
        $attributes = $this->normalizeFile($attributes);

        return $student->documents()->create([
            ...$attributes,
            'tenant_id' => $user->tenant_id,
        ]);
    }

    /** @param array<string, mixed> $attributes */
    public function updateForAdmin(User $user, StudentDocument $document, array $attributes): StudentDocument
    {
        $this->ensureAccess($user, $document->student);
        $this->ensureDocumentTypeUnchanged($document, $attributes['document_type'] ?? $document->document_type);
        $attributes = $this->normalizeFile($attributes);
        $previousPath = $document->file_path;

        $document->update($attributes);

        if (isset($attributes['file_path']) && $attributes['file_path'] !== $previousPath) {
            DocumentStorage::delete($previousPath);
        }

        return $document->refresh();
    }

    /** @param array<string, mixed> $attributes */
    public function createForStudent(User $user, Student $student, array $attributes): StudentDocument
    {
        $this->ensureStudentAccess($user, $student);
        $this->ensureDocumentTypeAvailable($student, $attributes['document_type'] ?? null);
        $attributes = $this->normalizeFile($attributes);

        return $student->documents()->create([
            ...$attributes,
            'tenant_id' => $student->tenant_id,
        ]);
    }

    /** @param array<string, mixed> $attributes */
    public function updateForStudent(User $user, StudentDocument $document, array $attributes): StudentDocument
    {
        $this->ensureStudentAccess($user, $document->student);
        $this->ensureDocumentTypeUnchanged($document, $attributes['document_type'] ?? $document->document_type);
        $attributes = $this->normalizeFile($attributes);
        $previousPath = $document->file_path;

        $document->update($attributes);

        if (isset($attributes['file_path']) && $attributes['file_path'] !== $previousPath) {
            DocumentStorage::delete($previousPath);
        }

        return $document->refresh();
    }

    public function deleteForAdmin(User $user, StudentDocument $document): void
    {
        $this->ensureAccess($user, $document->student);
        $path = $document->file_path;
        $document->delete();
        DocumentStorage::delete($path);
    }

    private function ensureAccess(User $user, ?Student $student): void
    {
        if ($student === null
            || $user->tenant_id === null
            || (string) $student->tenant_id !== (string) $user->tenant_id
            || (! $user->hasRole('admin') && ! $user->hasPermission('student.document.manage'))) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mengelola dokumen siswa', 403);
        }
    }

    private function ensureStudentAccess(User $user, ?Student $student): void
    {
        if ($student === null
            || $user->tenant_id === null
            || (string) $student->tenant_id !== (string) $user->tenant_id
            || (string) $student->user_id !== (string) $user->id) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda hanya dapat mengelola dokumen sendiri', 403);
        }
    }

    private function ensureDocumentTypeAvailable(Student $student, mixed $documentType, ?StudentDocument $except = null): void
    {
        if (! StudentDocument::isSupportedType($documentType, $student->nationality)) {
            throw new ApiException('DOCUMENT_TYPE_INVALID', 'Jenis dokumen tidak tersedia', 422);
        }

        $query = $student->documents()->where('document_type', $documentType);
        if ($except !== null) {
            $query->whereKeyNot($except->getKey());
        }

        if ($query->exists()) {
            throw new ApiException('DOCUMENT_TYPE_EXISTS', 'File untuk jenis dokumen ini sudah ter-upload. Gunakan fitur ubah dokumen.', 422);
        }
    }

    private function ensureDocumentTypeUnchanged(StudentDocument $document, mixed $documentType): void
    {
        if (! is_string($documentType)
            || (! StudentDocument::isSupportedType($documentType, $document->student?->nationality)
                && $documentType !== $document->document_type)) {
            throw new ApiException('DOCUMENT_TYPE_INVALID', 'Jenis dokumen tidak tersedia', 422);
        }

        if ($documentType !== $document->document_type) {
            throw new ApiException('DOCUMENT_TYPE_IMMUTABLE', 'Jenis dokumen tidak dapat diubah. Silakan ubah file pada baris dokumen yang sesuai.', 422);
        }
    }

    /** @param array<string, mixed> $attributes @return array<string, mixed> */
    private function normalizeFile(array $attributes): array
    {
        if (($attributes['file_path'] ?? null) instanceof UploadedFile) {
            $file = $attributes['file_path'];
            $path = DocumentStorage::store($file, 'students/documents');

            $attributes = [
                ...$attributes,
                'file_path' => $path,
                'original_name' => $file->getClientOriginalName(),
                ...DocumentStorage::storedFileMetadata($file, $path),
            ];
        } elseif (is_string($attributes['file_path'] ?? null) && filled($attributes['file_path'])) {
            DocumentStorage::assertManagedPath($attributes['file_path'], 'students/documents');
        }

        return $attributes;
    }
}
