<?php

namespace App\Models;

use App\Enums\PlatformQrisUsage;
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
 * @property list<string>|null $usages
 */
class PlatformQris extends Model
{
    /** @use HasFactory<PlatformQrisFactory> */
    use HasFactory;

    use HasUuids;

    public const string IMAGE_DIRECTORY = 'platform/qris';

    protected $table = 'platform_qris';

    protected $fillable = ['name', 'merchant_name', 'nmid', 'photo_qris', 'instructions', 'is_active', 'usages'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'usages' => 'array'];
    }

    protected static function booted(): void
    {
        static::saving(function (PlatformQris $qris): void {
            $qris->usages = array_values(array_unique($qris->usages ?? []));
            $qris->is_active = $qris->usages !== [];
        });

        static::saved(function (PlatformQris $qris): void {
            $qris->takeOverUsages();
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

    /**
     * The QRIS collecting a usage. Student bills also stop when the platform switches the QRIS payment
     * method off for every SSB; subscriptions do not, so a locked SSB can still pay.
     */
    public static function activeFor(PlatformQrisUsage $usage): ?self
    {
        if ($usage === PlatformQrisUsage::StudentBill && ! PlatformPaymentMethod::isEnabled('qris')) {
            return null;
        }

        return static::query()
            ->where('is_active', true)
            ->whereJsonContains('usages', $usage->value)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->first();
    }

    /** Each usage has exactly one QRIS, so saving a QRIS removes its usages from the others. */
    private function takeOverUsages(): void
    {
        foreach (static::query()->whereKeyNot($this->getKey())->get() as $other) {
            $remaining = array_values(array_diff($other->usages ?? [], $this->usages ?? []));

            if ($remaining !== ($other->usages ?? [])) {
                $other->forceFill(['usages' => $remaining, 'is_active' => $remaining !== []])->saveQuietly();
            }
        }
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
