<?php

namespace App\Models;

use App\Models\Concerns\HasTranslatedAttributes;
use App\Models\Concerns\ManagesRichEditorAttachments;
use App\Support\ImageStorage;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HomeBanner extends Model
{
    use HasFactory;
    use HasTranslatedAttributes;
    use HasUuids;
    use ManagesRichEditorAttachments;

    protected $fillable = ['tenant_id', 'image_path', 'description', 'description_id', 'sort_order', 'is_active'];

    protected $casts = ['sort_order' => 'integer', 'is_active' => 'boolean'];

    protected ?string $oldImagePathPendingDeletion = null;

    protected static function booted(): void
    {
        static::updating(function (HomeBanner $banner): void {
            if ($banner->isDirty('image_path')) {
                $banner->oldImagePathPendingDeletion = $banner->getRawOriginal('image_path');
            }
        });

        static::updated(function (HomeBanner $banner): void {
            ImageStorage::delete($banner->oldImagePathPendingDeletion, 'home-banners');
        });

        static::deleted(function (HomeBanner $banner): void {
            ImageStorage::delete($banner->getRawOriginal('image_path'), 'home-banners');
        });
    }

    /** @return list<string> */
    protected static function richEditorAttachmentAttributes(): array
    {
        return ['description'];
    }

    /** @return array<string, string> */
    protected static function translatedAttributeFormats(): array
    {
        return ['description' => 'html'];
    }

    /** @param string|array{id?: string|null, en?: string|null}|null $value */
    public function setDescriptionAttribute(string | array | null $value): void
    {
        $this->setTranslatedAttribute('description', $value);
    }

    public function getDescriptionAttribute(): ?string
    {
        return $this->translated('description');
    }

    public function getDescriptionIdAttribute(): ?string
    {
        return $this->translated('description');
    }

    public function setDescriptionIdAttribute(?string $value): void
    {
        $this->setTranslatedAttribute('description', $value);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
