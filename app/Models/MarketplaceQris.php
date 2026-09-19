<?php

namespace App\Models;

use App\Support\ImageStorage;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketplaceQris extends Model
{
    use HasUuids;

    protected $table = 'marketplace_qris';

    protected $fillable = ['tenant_id', 'photo_qris'];

    protected static function booted(): void
    {
        static::updated(function (MarketplaceQris $qris): void {
            if ($qris->wasChanged('photo_qris')) {
                static::deletePhoto($qris->getRawOriginal('photo_qris'));
            }
        });

        static::deleted(function (MarketplaceQris $qris): void {
            static::deletePhoto($qris->getRawOriginal('photo_qris'));
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    private static function deletePhoto(?string $path): void
    {
        ImageStorage::delete($path, 'marketplace/qris');
    }
}
