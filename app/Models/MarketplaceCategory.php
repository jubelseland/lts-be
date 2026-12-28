<?php

namespace App\Models;

use App\Enums\MarketplaceCategoryType;
use App\Enums\MarketplaceSizeScheme;
use App\Models\Concerns\HasTranslatedAttributes;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;
use LogicException;

class MarketplaceCategory extends Model
{
    /** @use HasFactory<\Database\Factories\MarketplaceCategoryFactory> */
    use HasFactory;

    use HasTranslatedAttributes;
    use HasUuids;

    protected $fillable = ['tenant_id', 'code', 'icon', 'name', 'name_id', 'sort_order', 'is_active'];

    protected $casts = ['name' => 'array', 'sort_order' => 'integer', 'is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::saving(function (MarketplaceCategory $category): void {
            $type = null;

            if ($category->isDirty('name') && ! $category->isDirty('code')) {
                $type = MarketplaceCategoryType::fromLegacyName($category->name_id);
            }

            $type ??= MarketplaceCategoryType::tryFrom((string) $category->code)
                ?? MarketplaceCategoryType::fromLegacyName($category->name_id);

            if (! $type instanceof MarketplaceCategoryType) {
                return;
            }

            $category->code = $type->value;
            $category->name = $type->name();
            $category->icon = $type->icon();
        });

        static::creating(function (MarketplaceCategory $category): void {
            $category->sort_order = (int) static::query()
                ->where('tenant_id', $category->tenant_id)
                ->max('sort_order') + 1;
        });

        static::updating(function (MarketplaceCategory $category): void {
            if (! $category->isDirty('code') || ! $category->changesSizeScheme((string) $category->code)) {
                return;
            }

            if ($category->products()->exists()) {
                throw ValidationException::withMessages(['code' => $category->sizeSchemeChangeRestrictionMessage()]);
            }
        });

        static::deleting(function (MarketplaceCategory $category): void {
            if ($category->hasProducts()) {
                throw new LogicException($category->deletionRestrictionMessage());
            }
        });
    }

    /** @param string|array{id?: string|null, en?: string|null}|null $value */
    public function setNameAttribute(string | array | null $value): void
    {
        $this->setTranslatedAttribute('name', $value);
    }

    public function getNameIdAttribute(): ?string
    {
        return $this->translated('name');
    }

    public function setNameIdAttribute(?string $value): void
    {
        $this->setTranslatedAttribute('name', $value);
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return HasMany<MarketplaceProduct, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(MarketplaceProduct::class);
    }

    public function hasProducts(): bool
    {
        return (int) ($this->getAttribute('products_count') ?? $this->products()->count()) > 0;
    }

    public function sizeScheme(): MarketplaceSizeScheme
    {
        return MarketplaceSizeScheme::forCategoryCode($this->code);
    }

    public function changesSizeScheme(string $code): bool
    {
        $originalCode = $this->exists ? $this->getRawOriginal('code') : $this->code;

        return MarketplaceSizeScheme::forCategoryCode(is_string($originalCode) ? $originalCode : null)
            !== MarketplaceSizeScheme::forCategoryCode($code);
    }

    public function sizeSchemeChangeRestrictionMessage(): string
    {
        return 'Kategori ini sudah dipakai produk, jadi hanya bisa diganti ke kategori dengan jenis ukuran yang sama.';
    }

    public function deletionRestrictionMessage(): string
    {
        return 'Kategori tidak dapat dihapus karena masih digunakan oleh produk. Pindahkan atau hapus produk terlebih dahulu.';
    }
}
