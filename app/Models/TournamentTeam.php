<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class TournamentTeam extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['tenant_id', 'tournament_id', 'name', 'squad_id'];

    protected static function booted(): void
    {
        static::saving(function (TournamentTeam $team): void {
            if ($team->squad_id !== null && ! Squad::query()
                ->whereKey($team->squad_id)
                ->where('tenant_id', $team->tenant_id)
                ->exists()) {
                throw ValidationException::withMessages(['squad_id' => 'Tim asal harus berasal dari tenant yang sama.']);
            }

            if ($team->exists && $team->isDirty(['name', 'squad_id']) && $team->competitionEntries()->exists()) {
                throw ValidationException::withMessages(['name' => 'Nama dan kelompok usia tim tidak dapat diubah setelah didaftarkan ke kompetisi.']);
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function squad(): BelongsTo
    {
        return $this->belongsTo(Squad::class);
    }

    public function rosters(): HasMany
    {
        return $this->hasMany(TournamentRoster::class);
    }

    public function matches(): HasMany
    {
        return $this->hasMany(TournamentMatch::class);
    }

    public function scheduleTemplates(): HasMany
    {
        return $this->hasMany(TrainingScheduleTemplate::class);
    }

    public function trainingSessions(): HasMany
    {
        return $this->hasMany(TrainingSession::class);
    }

    public function competitionEntries(): HasMany
    {
        return $this->hasMany(CompetitionEntry::class, 'tournament_team_id');
    }
}
