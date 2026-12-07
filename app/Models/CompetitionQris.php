<?php

namespace App\Models;

use App\Support\ImageStorage;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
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
class CompetitionQris extends Model
{
    use HasUuids;

    protected $table = 'competition_qris';

    protected $fillable = [
        'name',
        'merchant_name',
        'nmid',
        'photo_qris',
        'instructions',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (CompetitionQris $qris): void {
            $qris->is_active = true;
        });

        static::saved(function (CompetitionQris $qris): void {
            static::query()
                ->whereKeyNot($qris->getKey())
                ->where('is_active', true)
                ->update(['is_active' => false]);
        });

        static::updated(function (CompetitionQris $qris): void {
            if ($qris->wasChanged('photo_qris')) {
                self::deletePhoto($qris->getRawOriginal('photo_qris'));
            }
        });

        static::deleted(function (CompetitionQris $qris): void {
            self::deletePhoto($qris->getRawOriginal('photo_qris'));
        });
    }

    public static function active(): ?self
    {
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

    private static function deletePhoto(?string $path): void
    {
        ImageStorage::delete($path, 'competition/qris');
    }
}
