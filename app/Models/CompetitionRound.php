<?php

namespace App\Models;

use App\Enums\CompetitionRoundKind;
use App\Enums\CompetitionStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * @property-read CompetitionCategory $category
 */
class CompetitionRound extends Model
{
    /** @use HasFactory<\Database\Factories\CompetitionRoundFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = ['competition_category_id', 'name', 'code', 'kind', 'sort_order', 'expected_participants'];

    protected function casts(): array
    {
        return [
            'kind' => CompetitionRoundKind::class,
            'sort_order' => 'integer',
            'expected_participants' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (CompetitionRound $round): void {
            $round->name = Str::squish($round->name);
            $round->normalized_name = Str::lower($round->name);
            $round->code = filled($round->code) ? Str::upper(Str::squish($round->code)) : null;
            $round->normalized_code = $round->code === null ? null : Str::lower($round->code);

            if (blank($round->name)) {
                throw ValidationException::withMessages(['name' => 'Nama babak wajib diisi.']);
            }

            if ($round->expected_participants !== null && $round->expected_participants < 2) {
                throw ValidationException::withMessages(['expected_participants' => 'Jumlah peserta yang diharapkan minimal dua.']);
            }

            if (! $round->definitionIsEditable()) {
                throw ValidationException::withMessages(['round' => 'Definisi babak tidak dapat diubah setelah kompetisi dimulai.']);
            }

            if ($round->exists && $round->isDirty('sort_order')) {
                $round->assertMatchSourceOrderRemainsValid();
            }
        });
    }

    /** @return BelongsTo<CompetitionCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(CompetitionCategory::class, 'competition_category_id');
    }

    /** @return HasMany<CompetitionMatch, $this> */
    public function matches(): HasMany
    {
        return $this->hasMany(CompetitionMatch::class, 'competition_round_id');
    }

    private function definitionIsEditable(): bool
    {
        $category = $this->category()->with('competition')->firstOrFail();

        return in_array($category->competition->status, [CompetitionStatus::Draft, CompetitionStatus::Registration], true)
            || ($category->knockout_qualifier_count !== null && $category->isFirstPhaseClosed());
    }

    private function assertMatchSourceOrderRemainsValid(): void
    {
        $matches = CompetitionMatch::query()->with([
            'round', 'homeSourceMatch.round', 'awaySourceMatch.round',
        ])->where('competition_category_id', $this->competition_category_id)->get();

        foreach ($matches as $match) {
            $targetOrder = $match->competition_round_id === $this->getKey()
                ? (int) $this->sort_order
                : $match->round?->sort_order;

            foreach ([$match->homeSourceMatch, $match->awaySourceMatch] as $source) {
                if ($source === null) {
                    continue;
                }

                $sourceOrder = $source->competition_round_id === $this->getKey()
                    ? (int) $this->sort_order
                    : $source->round?->sort_order;

                if ($sourceOrder === null || $targetOrder === null || $sourceOrder >= $targetOrder) {
                    throw ValidationException::withMessages(['sort_order' => 'Urutan babak tidak dapat diubah karena pertandingan sudah menggunakannya sebagai sumber.']);
                }
            }
        }
    }

    public function delete(): ?bool
    {
        if ($this->matches()->exists()) {
            throw ValidationException::withMessages(['round' => 'Babak yang sudah digunakan pertandingan tidak dapat dihapus.']);
        }

        if (! $this->definitionIsEditable()) {
            throw ValidationException::withMessages(['round' => 'Definisi babak tidak dapat dihapus setelah kompetisi dimulai.']);
        }

        return parent::delete();
    }
}
