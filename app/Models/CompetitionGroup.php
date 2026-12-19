<?php

namespace App\Models;

use App\Enums\CompetitionCategoryFormat;
use App\Enums\CompetitionStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * @property string $competition_category_id
 * @property-read CompetitionCategory $category
 */
class CompetitionGroup extends Model
{
    /** @use HasFactory<\Database\Factories\CompetitionGroupFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = ['competition_category_id', 'name', 'sort_order', 'max_entries'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'max_entries' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (CompetitionGroup $group): void {
            if ($group->category->format() === CompetitionCategoryFormat::LeaguePlayoff) {
                throw ValidationException::withMessages(['group' => 'Liga lalu playoff tidak memakai grup. Untuk grup lalu knockout, buat kompetisi berjenis CUP.']);
            }

            if (! in_array($group->category->competition->status, [CompetitionStatus::Draft, CompetitionStatus::Registration], true)) {
                throw ValidationException::withMessages(['group' => 'Struktur grup tidak dapat diubah setelah kompetisi dimulai.']);
            }

            $group->name = Str::squish($group->name);
            $group->normalized_name = Str::lower($group->name);

            if (blank($group->name)) {
                throw ValidationException::withMessages(['name' => 'Nama grup wajib diisi.']);
            }

            if ($group->max_entries !== null && $group->max_entries < 1) {
                throw ValidationException::withMessages(['max_entries' => 'Kapasitas grup harus lebih besar dari nol.']);
            }
        });
    }

    /** @return BelongsTo<CompetitionCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(CompetitionCategory::class, 'competition_category_id');
    }

    /** @return HasMany<CompetitionGroupEntry, $this> */
    public function groupEntries(): HasMany
    {
        return $this->hasMany(CompetitionGroupEntry::class)->orderBy('sort_order')->orderBy('created_at');
    }

    /** @return HasMany<CompetitionMatch, $this> */
    public function matches(): HasMany
    {
        return $this->hasMany(CompetitionMatch::class, 'competition_group_id');
    }

    public function delete(): ?bool
    {
        if ($this->matches()->exists()) {
            throw ValidationException::withMessages(['group' => 'Grup yang sudah digunakan pertandingan tidak dapat dihapus.']);
        }

        if ($this->groupEntries()->exists()) {
            throw ValidationException::withMessages(['group' => 'Grup dengan peserta tidak dapat dihapus.']);
        }

        if (! in_array($this->category->competition->status, [CompetitionStatus::Draft, CompetitionStatus::Registration], true)) {
            throw ValidationException::withMessages(['group' => 'Struktur grup tidak dapat diubah setelah kompetisi dimulai.']);
        }

        return parent::delete();
    }
}
