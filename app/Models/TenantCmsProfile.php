<?php

namespace App\Models;

use App\Enums\CmsPublicationStatus;
use App\Support\DocumentStorage;
use App\Support\ImageStorage;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantCmsProfile extends Model
{
    use HasFactory;
    use HasUuids;

    public const DOCUMENT_DIRECTORY = 'tenant-cms/documents';

    public static function imageDirectory(string $tenantId): string
    {
        return 'tenant-cms/profile-images/' . $tenantId;
    }

    protected $fillable = [
        'tenant_id', 'vision', 'missions', 'curriculum', 'curriculum_description', 'facilities',
        'registration_open', 'registration_label', 'registration_quota', 'registration_deadline',
        'trial_enabled', 'trial_duration_days',
        'registration_age_groups', 'registration_note', 'registration_cta_title', 'registration_cta_description',
        'registration_fee_title', 'registration_fee_description', 'monthly_tuition_title', 'monthly_tuition_description',
        'registration_fee', 'registration_fee_period',
        'registration_includes', 'monthly_tuition', 'tuition_period', 'tuition_includes', 'payment_methods',
        'documents', 'homebase_image_path', 'status', 'published_at',
    ];

    protected function casts(): array
    {
        return [
            'missions' => 'array',
            'facilities' => 'array',
            'registration_open' => 'boolean',
            'registration_quota' => 'integer',
            'trial_enabled' => 'boolean',
            'trial_duration_days' => 'integer',
            'registration_deadline' => 'date',
            'registration_fee' => 'integer',
            'registration_includes' => 'array',
            'monthly_tuition' => 'integer',
            'tuition_includes' => 'array',
            'payment_methods' => 'array',
            'documents' => 'array',
            'status' => CmsPublicationStatus::class,
            'published_at' => 'immutable_datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    protected static function booted(): void
    {
        static::updated(function (TenantCmsProfile $profile): void {
            if ($profile->wasChanged('homebase_image_path')) {
                ImageStorage::delete($profile->getRawOriginal('homebase_image_path'), self::imageDirectory((string) $profile->tenant_id));
            }

            if ($profile->wasChanged('documents')) {
                $oldDocuments = json_decode((string) $profile->getRawOriginal('documents'), true) ?: [];
                $oldPaths = collect($oldDocuments)->pluck('file_path')->filter()->all();
                $currentPaths = collect($profile->documents ?? [])->pluck('file_path')->filter()->all();

                foreach (array_diff($oldPaths, $currentPaths) as $path) {
                    $directory = self::DOCUMENT_DIRECTORY . '/' . $profile->tenant_id;
                    DocumentStorage::assertManagedPath((string) $path, $directory);
                    DocumentStorage::delete((string) $path);
                }
            }
        });

        static::deleted(function (TenantCmsProfile $profile): void {
            ImageStorage::delete($profile->homebase_image_path, self::imageDirectory((string) $profile->tenant_id));

            foreach (collect($profile->documents ?? [])->pluck('file_path')->filter() as $path) {
                $directory = self::DOCUMENT_DIRECTORY . '/' . $profile->tenant_id;
                DocumentStorage::assertManagedPath((string) $path, $directory);
                DocumentStorage::delete((string) $path);
            }
        });
    }
}
