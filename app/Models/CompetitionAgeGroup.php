<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class CompetitionAgeGroup extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['name', 'age', 'is_active'];

    protected function casts(): array
    {
        return [
            'age' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(function (CompetitionAgeGroup $ageGroup): void {
            if ($ageGroup->wasChanged(['name', 'age'])) {
                $updates = ['updated_at' => now()];

                if ($ageGroup->wasChanged('name')) {
                    $updates['name'] = $ageGroup->name;
                }

                if ($ageGroup->wasChanged('age')) {
                    $updates['code'] = 'U' . $ageGroup->age;
                }

                CompetitionCategory::query()
                    ->where('competition_age_group_id', $ageGroup->getKey())
                    ->update($updates);
            }
        });

        static::deleting(function (CompetitionAgeGroup $ageGroup): void {
            if ($ageGroup->competitionCategories()->exists()) {
                throw ValidationException::withMessages([
                    'age_group' => 'Kelompok usia sudah digunakan pada kompetisi. Nonaktifkan kelompok usia untuk mempertahankan riwayat.',
                ]);
            }
        });
    }

    /** @return HasMany<CompetitionCategory, $this> */
    public function competitionCategories(): HasMany
    {
        return $this->hasMany(CompetitionCategory::class, 'competition_age_group_id');
    }
}
