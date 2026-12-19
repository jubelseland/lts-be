<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The order an organiser recorded after a draw for teams that stay level on every standings criterion.
 *
 * @property string $competition_category_id
 * @property string|null $competition_group_id
 * @property string $competition_entry_id
 * @property int $position
 */
class CompetitionStandingOverride extends Model
{
    /** @use HasFactory<\Database\Factories\CompetitionStandingOverrideFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = [
        'competition_category_id', 'competition_group_id', 'competition_entry_id', 'position', 'decided_by_lts_user_id',
    ];

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }

    /** @return BelongsTo<CompetitionCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(CompetitionCategory::class, 'competition_category_id');
    }

    /** @return BelongsTo<CompetitionGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(CompetitionGroup::class, 'competition_group_id');
    }

    /** @return BelongsTo<CompetitionEntry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(CompetitionEntry::class, 'competition_entry_id');
    }
}
