<?php

namespace App\Models;

use App\Support\ImageStorage;
use Database\Factories\PlatformQrisFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * @property string $id
 * @property string $name
 * @property string|null $merchant_name
 * @property string|null $nmid
 * @property string $photo_qris
 * @property string|null $instructions
 * @property bool $is_active
 */
class PlatformQris extends Model
{
    /** @use HasFactory<PlatformQrisFactory> */
    use HasFactory;

    use HasUuids;

    public const string IMAGE_DIRECTORY = 'platform/qris';

    protected $table = 'platform_qris';

    protected $fillable = ['name', 'merchant_name', 'nmid', 'photo_qris', 'instructions', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (PlatformQris $qris): void {
            $qris->is_active = true;
        });

        static::saved(function (PlatformQris $qris): void {
            static::query()
                ->whereKeyNot($qris->getKey())
                ->where('is_active', true)
                ->update(['is_active' => false]);
        });

        static::updated(function (PlatformQris $qris): void {
            if ($qris->wasChanged('photo_qris')) {
                ImageStorage::delete($qris->getRawOriginal('photo_qris'), self::IMAGE_DIRECTORY);
            }
        });

        static::deleted(function (PlatformQris $qris): void {
            ImageStorage::delete($qris->getRawOriginal('photo_qris'), self::IMAGE_DIRECTORY);
        });
    }

    /** Null when the platform has switched the QRIS payment method off for every SSB. */
    public static function active(): ?self
    {
        if (! PlatformPaymentMethod::isEnabled('qris')) {
            return null;
        }

        return static::query()
            ->where('is_active', true)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->first();
    }

    public function photoUrl(): ?string
    {
        if (blank($this->photo_qris)) {
            return null;
        }

        try {
            if (Storage::disk('s3')->exists($this->photo_qris)) {
                return ImageStorage::temporaryUrl($this->photo_qris);
            }
        } catch (Throwable) {
            // Fall back to public URL resolution when temporaryUrl is unsupported.
        }

        return ImageStorage::publicUrl($this->photo_qris);
    }
}
