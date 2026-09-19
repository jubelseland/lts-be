<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentDocument extends Model
{
    public const TYPE_FAMILY_CARD = 'family_card';

    public const TYPE_BIRTH_CERTIFICATE = 'birth_certificate';

    public const TYPE_NISN = 'nisn';

    public const TYPE_LATEST_DIPLOMA = 'latest_diploma';

    public const TYPE_KIA = 'kia';

    public const TYPE_BPJS_TK = 'bpjs_tk';

    public const TYPE_KITAS = 'kitas';

    public const TYPE_PASSPORT = 'passport';

    /** @deprecated This type is kept only so existing records remain readable. */
    public const TYPE_FOREIGN_BIRTH_CERTIFICATE = 'foreign_birth_certificate';

    use HasFactory;
    use HasUuids;

    protected $fillable = ['tenant_id', 'student_id', 'document_type', 'file_path', 'original_name', 'mime_type', 'file_size'];

    protected $casts = ['file_size' => 'integer'];

    /** @return array<string, string> */
    public static function documentTypeOptions(?string $nationality = Student::NATIONALITY_WNI): array
    {
        return collect(self::documentTypeDefinitions($nationality))
            ->pluck('label', 'code')
            ->all();
    }

    /**
     * @return array<string, array{id: string, en: string}>
     */
    public static function documentTypeLabels(?string $nationality = Student::NATIONALITY_WNI): array
    {
        return collect(self::documentTypeDefinitions($nationality))
            ->mapWithKeys(fn (array $definition): array => [$definition['code'] => $definition['labels']])
            ->all();
    }

    public static function documentTypeLabel(?string $type, ?string $nationality = Student::NATIONALITY_WNI): ?string
    {
        if ($type === null) {
            return null;
        }

        return self::documentTypeOptions($nationality)[$type]
            ?? self::allDocumentTypeLabels()[$type]['id']
            ?? $type;
    }

    /** @return array{id: string|null, en: string|null} */
    public static function documentTypeLabelPayload(?string $type, ?string $nationality = Student::NATIONALITY_WNI): array
    {
        return self::documentTypeLabels($nationality)[$type]
            ?? self::allDocumentTypeLabels()[$type]
            ?? ['id' => $type, 'en' => $type];
    }

    public static function isSupportedType(?string $type, ?string $nationality = Student::NATIONALITY_WNI): bool
    {
        return is_string($type) && array_key_exists($type, self::documentTypeOptions($nationality));
    }

    /** @return list<array{code: string, label: string, labels: array{id: string, en: string}, is_required: bool}> */
    public static function documentTypeDefinitions(?string $nationality = Student::NATIONALITY_WNI): array
    {
        if ($nationality === Student::NATIONALITY_WNA) {
            return [
                ['code' => self::TYPE_KITAS, 'label' => 'KITAS', 'labels' => ['id' => 'KITAS', 'en' => 'KITAS'], 'is_required' => true],
                ['code' => self::TYPE_PASSPORT, 'label' => 'Passport', 'labels' => ['id' => 'Passport', 'en' => 'Passport'], 'is_required' => true],
                ['code' => self::TYPE_LATEST_DIPLOMA, 'label' => 'Latest Diploma', 'labels' => ['id' => 'Latest Diploma', 'en' => 'Latest Diploma'], 'is_required' => false],
            ];
        }

        return [
            ['code' => self::TYPE_FAMILY_CARD, 'label' => 'Kartu Keluarga', 'labels' => ['id' => 'Kartu Keluarga', 'en' => 'Family Card'], 'is_required' => true],
            ['code' => self::TYPE_BIRTH_CERTIFICATE, 'label' => 'Akta Kelahiran', 'labels' => ['id' => 'Akta Kelahiran', 'en' => 'Birth Certificate'], 'is_required' => true],
            ['code' => self::TYPE_NISN, 'label' => 'NISN', 'labels' => ['id' => 'NISN', 'en' => 'NISN'], 'is_required' => true],
            ['code' => self::TYPE_LATEST_DIPLOMA, 'label' => 'Ijazah Terakhir', 'labels' => ['id' => 'Ijazah Terakhir', 'en' => 'Latest Diploma'], 'is_required' => true],
            ['code' => self::TYPE_KIA, 'label' => 'KIA', 'labels' => ['id' => 'KIA', 'en' => 'Child Identity Card'], 'is_required' => false],
            ['code' => self::TYPE_BPJS_TK, 'label' => 'BPJS TK', 'labels' => ['id' => 'BPJS TK', 'en' => 'Employment BPJS'], 'is_required' => false],
        ];
    }

    /** @return array<string, array{id: string, en: string}> */
    private static function allDocumentTypeLabels(): array
    {
        return [
            ...self::documentTypeLabels(Student::NATIONALITY_WNI),
            ...self::documentTypeLabels(Student::NATIONALITY_WNA),
            self::TYPE_FOREIGN_BIRTH_CERTIFICATE => ['id' => 'Birth Certificate', 'en' => 'Birth Certificate'],
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
