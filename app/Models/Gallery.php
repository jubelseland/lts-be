<?php

namespace App\Models;

use App\Enums\CmsPublicationStatus;
use App\Models\Concerns\HasCmsPublication;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Gallery extends Model
{
    use HasCmsPublication;

    /** @use HasFactory<\Database\Factories\GalleryFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = [
        'tenant_id',
        'title',
        'slug',
        'description',
        'status',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => CmsPublicationStatus::class,
            'published_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Gallery $gallery): void {
            if ($gallery->status === CmsPublicationStatus::Published && $gallery->published_at === null) {
                $gallery->published_at = now()->toImmutable();
            }
        });

        static::deleting(function (Gallery $gallery): void {
            $gallery->items()->get()->each(fn (GalleryItem $item): ?bool => $item->delete());
        });
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return HasMany<GalleryItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(GalleryItem::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @param Builder<static> $query
     * @return Builder<static>
     */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->published();
    }
}
