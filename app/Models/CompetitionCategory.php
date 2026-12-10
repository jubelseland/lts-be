<?php

namespace App\Models;

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionTemplateFormat;
use App\Enums\CompetitionType;
use App\Enums\StandingsTieBreaker;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * @property string $competition_id
 * @property string $name
 * @property bool $is_active
 * @property int|null $max_roster_size
 * @property list<string> $standings_tie_breakers
 * @property-read Competition $competition
 */
class CompetitionCategory extends Model
{
    /** @use HasFactory<\Database\Factories\CompetitionCategoryFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = [
        'competition_id', 'competition_age_group_id', 'name', 'code', 'slug', 'sort_order', 'is_active', 'notes',
        'max_roster_size', 'competition_template_id', 'team_limit',
        'points_for_win', 'points_for_draw', 'points_for_loss', 'standings_tie_breakers', 'registration_fee',
    ];

    protected $attributes = [
        'points_for_win' => 3,
        'points_for_draw' => 1,
        'points_for_loss' => 0,
        'standings_tie_breakers' => '["goal_difference","goals_for","head_to_head_points","head_to_head_goal_difference","head_to_head_goals_for"]',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'max_roster_size' => 'integer',
            'team_limit' => 'integer',
            'points_for_win' => 'integer',
            'points_for_draw' => 'integer',
            'points_for_loss' => 'integer',
            'standings_tie_breakers' => 'array',
            'registration_fee' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (CompetitionCategory $category): void {
            $category->syncNameFromAgeGroup();

            if (blank($category->slug)) {
                $baseSlug = Str::slug($category->name) ?: 'category';
                $category->slug = $baseSlug;
                $suffix = 2;

                while (static::query()->where('competition_id', $category->competition_id)->where('slug', $category->slug)->exists()) {
                    $category->slug = $baseSlug . '-' . $suffix++;
                }
            }
        });

        static::saving(function (CompetitionCategory $category): void {
            $category->syncNameFromAgeGroup();

            if ($category->exists && $category->isDirty('slug')) {
                throw ValidationException::withMessages(['slug' => 'Slug kategori tidak dapat diubah setelah dibuat.']);
            }

            if ($category->max_roster_size !== null && $category->max_roster_size < 1) {
                throw ValidationException::withMessages(['max_roster_size' => 'Batas pemain harus lebih besar dari nol.']);
            }

            $competitionType = $category->competition()->value('type');
            $competitionTypeValue = $competitionType instanceof CompetitionType ? $competitionType->value : (string) $competitionType;
            $templateFormat = $category->competition_template_id === null
                ? null
                : CompetitionTemplate::query()->whereKey($category->competition_template_id)->value('format');
            $templateFormatValue = $templateFormat instanceof CompetitionTemplateFormat ? $templateFormat->value : $templateFormat;

            if ($competitionTypeValue === CompetitionType::Tournament->value) {
                if ($category->competition_template_id === null || $category->team_limit === null) {
                    throw ValidationException::withMessages(['competition_template_id' => 'Template CUP dan batas tim wajib diatur.']);
                }

                if (! in_array($category->team_limit, [2, 4, 8, 16, 32, 64], true)) {
                    throw ValidationException::withMessages(['team_limit' => 'Batas tim CUP harus 2, 4, 8, 16, 32, atau 64 tim.']);
                }

                if (! in_array($templateFormatValue, [
                    CompetitionTemplateFormat::SingleMatch->value,
                    CompetitionTemplateFormat::HomeAway->value,
                ], true)) {
                    throw ValidationException::withMessages(['competition_template_id' => 'Pilih template CUP yang sesuai.']);
                }
            } elseif ($competitionTypeValue === CompetitionType::League->value) {
                if ($category->team_limit !== null && $category->team_limit < 2) {
                    throw ValidationException::withMessages(['team_limit' => 'Batas tim Liga minimal 2 tim atau kosongkan untuk tanpa batas.']);
                }

                if ($category->competition_template_id !== null && ! in_array($templateFormatValue, [
                    CompetitionTemplateFormat::LeagueSingleRound->value,
                    CompetitionTemplateFormat::LeagueHomeAway->value,
                ], true)) {
                    throw ValidationException::withMessages(['competition_template_id' => 'Pilih template Liga yang sesuai.']);
                }
            } elseif ($category->competition_template_id !== null || $category->team_limit !== null) {
                throw ValidationException::withMessages(['competition_template_id' => 'Template dan batas tim ini hanya berlaku untuk kompetisi CUP atau Liga.']);
            }

            if ($category->exists && $category->isDirty(['competition_template_id', 'team_limit']) && $category->bracket()->exists()) {
                throw ValidationException::withMessages(['competition_template_id' => 'Template dan batas tim tidak dapat diubah setelah bagan dibuat.']);
            }

            if ($category->team_limit !== null && $category->isDirty('team_limit')
                && $category->entries()->whereNotIn('status', [CompetitionEntryStatus::Rejected, CompetitionEntryStatus::Withdrawn])->count() > $category->team_limit) {
                throw ValidationException::withMessages(['team_limit' => 'Batas tim tidak dapat lebih kecil dari jumlah pendaftaran aktif saat ini.']);
            }

            if ($category->competition_template_id !== null
                && ! CompetitionTemplate::query()->whereKey($category->competition_template_id)->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['competition_template_id' => 'Template kompetisi yang dipilih tidak tersedia.']);
            }

            if ($category->registration_fee !== null) {
                $fee = $category->getAttributes()['registration_fee'] ?? null;

                if (filter_var($fee, FILTER_VALIDATE_INT) === false || (int) $fee < 0) {
                    throw ValidationException::withMessages(['registration_fee' => 'Biaya pendaftaran harus berupa bilangan bulat Rupiah nol atau lebih.']);
                }

                $competitionStatus = $category->competition()->first()?->status;

                if ($category->exists && $category->isDirty('registration_fee')
                    && ! in_array($competitionStatus, [CompetitionStatus::Draft, CompetitionStatus::Registration], true)) {
                    throw ValidationException::withMessages(['registration_fee' => 'Biaya pendaftaran tidak dapat diubah setelah kompetisi dimulai.']);
                }
            }

            $standingsFields = ['points_for_win', 'points_for_draw', 'points_for_loss', 'standings_tie_breakers'];
            if ($category->exists && $category->isDirty($standingsFields)
                && ! in_array($category->competition()->value('status'), [CompetitionStatus::Draft->value, CompetitionStatus::Registration->value], true)) {
                throw ValidationException::withMessages(['standings_tie_breakers' => 'Aturan klasemen tidak dapat diubah setelah kompetisi dimulai.']);
            }

            foreach (['points_for_win', 'points_for_draw', 'points_for_loss'] as $field) {
                $value = $category->getAttributes()[$field] ?? null;
                if (filter_var($value, FILTER_VALIDATE_INT) === false || (int) $value < 0) {
                    throw ValidationException::withMessages([$field => 'Poin hasil harus berupa bilangan bulat nol atau lebih.']);
                }
            }

            $tieBreakers = $category->getAttributes()['standings_tie_breakers'] ?? null;
            if (is_string($tieBreakers)) {
                $tieBreakers = json_decode($tieBreakers, true);
            }
            $allowedTieBreakers = array_column(StandingsTieBreaker::cases(), 'value');
            if (! is_array($tieBreakers) || array_values($tieBreakers) !== $tieBreakers) {
                throw ValidationException::withMessages(['standings_tie_breakers' => 'Urutan pemecah seri harus berisi kriteria yang valid tanpa duplikasi.']);
            }

            $validatedTieBreakers = [];
            foreach ($tieBreakers as $tieBreaker) {
                if (! is_string($tieBreaker)) {
                    throw ValidationException::withMessages(['standings_tie_breakers' => 'Urutan pemecah seri harus berisi kriteria yang valid tanpa duplikasi.']);
                }

                $validatedTieBreakers[] = $tieBreaker;
            }

            if (count($validatedTieBreakers) !== count(array_unique($validatedTieBreakers))
                || array_diff($validatedTieBreakers, $allowedTieBreakers) !== []) {
                throw ValidationException::withMessages(['standings_tie_breakers' => 'Urutan pemecah seri harus berisi kriteria yang valid tanpa duplikasi.']);
            }
        });
    }

    /** @return BelongsTo<Competition, $this> */
    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }

    /** @return BelongsTo<CompetitionAgeGroup, $this> */
    public function ageGroup(): BelongsTo
    {
        return $this->belongsTo(CompetitionAgeGroup::class, 'competition_age_group_id');
    }

    /** @return HasMany<CompetitionEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(CompetitionEntry::class, 'competition_category_id');
    }

    /** @return HasMany<CompetitionGroup, $this> */
    public function groups(): HasMany
    {
        return $this->hasMany(CompetitionGroup::class, 'competition_category_id')->orderBy('sort_order')->orderBy('name');
    }

    /** @return HasMany<CompetitionRound, $this> */
    public function rounds(): HasMany
    {
        return $this->hasMany(CompetitionRound::class, 'competition_category_id')->orderBy('sort_order')->orderBy('name');
    }

    /** @return BelongsTo<CompetitionTemplate, $this> */
    public function competitionTemplate(): BelongsTo
    {
        return $this->belongsTo(CompetitionTemplate::class, 'competition_template_id');
    }

    /** @return HasOne<CompetitionBracket, $this> */
    public function bracket(): HasOne
    {
        return $this->hasOne(CompetitionBracket::class, 'competition_category_id');
    }

    /** @return HasMany<CompetitionMatch, $this> */
    public function matches(): HasMany
    {
        return $this->hasMany(CompetitionMatch::class, 'competition_category_id');
    }

    /** @return HasMany<CompetitionStanding, $this> */
    public function standings(): HasMany
    {
        return $this->hasMany(CompetitionStanding::class, 'competition_category_id');
    }

    /** @return HasMany<CompetitionPlayerStatistic, $this> */
    public function playerStatistics(): HasMany
    {
        return $this->hasMany(CompetitionPlayerStatistic::class, 'competition_category_id');
    }

    public function delete(): ?bool
    {
        throw ValidationException::withMessages(['category' => 'Kategori tidak dapat dihapus. Nonaktifkan kategori untuk mempertahankan riwayat.']);
    }

    private function syncNameFromAgeGroup(): void
    {
        if (blank($this->competition_age_group_id)) {
            throw ValidationException::withMessages(['competition_age_group_id' => 'Kelompok usia wajib dipilih.']);
        }

        $ageGroup = CompetitionAgeGroup::query()->whereKey($this->competition_age_group_id)->first(['name', 'age']);

        if (! $ageGroup) {
            throw ValidationException::withMessages(['competition_age_group_id' => 'Kelompok usia yang dipilih tidak ditemukan.']);
        }

        $this->name = $ageGroup->name;

        if (! $this->exists || $this->isDirty('competition_age_group_id') || blank($this->code)) {
            $this->code = 'U' . $ageGroup->age;
        }
    }
}
