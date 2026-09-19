<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TournamentMatch extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['tenant_id', 'tournament_id', 'tournament_team_id', 'opponent', 'match_date', 'location', 'score_for', 'score_against', 'result', 'notes'];

    protected $casts = ['match_date' => 'datetime', 'score_for' => 'integer', 'score_against' => 'integer'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function tournamentTeam(): BelongsTo
    {
        return $this->belongsTo(TournamentTeam::class);
    }
}
