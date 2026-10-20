<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class AchievementType extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['tenant_id', 'name', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::deleting(function (AchievementType $achievementType): void {
            if ($achievementType->hasRelatedRecords()) {
                throw new LogicException($achievementType->deletionRestrictionMessage());
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function achievements(): HasMany
    {
        return $this->hasMany(PlayerAchievement::class);
    }

    public function hasRelatedRecords(): bool
    {
        $count = array_key_exists('achievements_count', $this->getAttributes())
            ? (int) $this->getAttribute('achievements_count')
            : $this->achievements()->count();

        return $count > 0;
    }

    public function deletionRestrictionMessage(): string
    {
        $count = array_key_exists('achievements_count', $this->getAttributes())
            ? (int) $this->getAttribute('achievements_count')
            : $this->achievements()->count();

        return "Jenis prestasi tidak dapat dihapus karena masih digunakan oleh data prestasi ({$count}).";
    }
}
