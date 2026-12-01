<?php

namespace App\Models;

use App\Enums\MatchLineupRole;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * @property MatchLineupRole $role
 * @property-read CompetitionRoster $roster
 */
class MatchLineup extends Model
{
    use HasUuids;

    protected bool $mutationAuthorized = false;

    protected $fillable = ['competition_match_id', 'competition_roster_id', 'role', 'is_captain', 'sort_order'];

    protected function casts(): array
    {
        return [
            'role' => MatchLineupRole::class,
            'is_captain' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (MatchLineup $lineup): void {
            if (! $lineup->mutationAuthorized) {
                throw ValidationException::withMessages(['lineup' => 'Perubahan susunan pemain harus melalui alur resmi.']);
            }

            $lineup->mutationAuthorized = false;
        });

        static::deleting(function (MatchLineup $lineup): void {
            if (! $lineup->mutationAuthorized) {
                throw ValidationException::withMessages(['lineup' => 'Susunan pemain hanya dapat diubah melalui alur resmi.']);
            }

            $lineup->mutationAuthorized = false;
        });
    }

    public function authorizeMutation(): void
    {
        $this->mutationAuthorized = true;
    }

    /** @return BelongsTo<CompetitionMatch, $this> */
    public function match(): BelongsTo
    {
        return $this->belongsTo(CompetitionMatch::class, 'competition_match_id');
    }

    /** @return BelongsTo<CompetitionRoster, $this> */
    public function roster(): BelongsTo
    {
        return $this->belongsTo(CompetitionRoster::class, 'competition_roster_id');
    }
}
