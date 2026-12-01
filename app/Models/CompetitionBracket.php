<?php

namespace App\Models;

use App\Enums\CompetitionBracketStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompetitionBracket extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = [
        'competition_category_id', 'competition_template_id', 'status', 'generated_by_lts_user_id',
        'generated_at', 'locked_by_lts_user_id', 'locked_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => CompetitionBracketStatus::class,
            'generated_at' => 'immutable_datetime',
            'locked_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<CompetitionCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(CompetitionCategory::class, 'competition_category_id');
    }

    /** @return BelongsTo<CompetitionTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(CompetitionTemplate::class, 'competition_template_id');
    }

    /** @return BelongsTo<LtsUser, $this> */
    public function generator(): BelongsTo
    {
        return $this->belongsTo(LtsUser::class, 'generated_by_lts_user_id');
    }

    /** @return BelongsTo<LtsUser, $this> */
    public function locker(): BelongsTo
    {
        return $this->belongsTo(LtsUser::class, 'locked_by_lts_user_id');
    }

    /** @return HasMany<CompetitionBracketTie, $this> */
    public function ties(): HasMany
    {
        return $this->hasMany(CompetitionBracketTie::class, 'competition_bracket_id');
    }
}
