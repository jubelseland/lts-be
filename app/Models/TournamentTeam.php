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

    protected $fillable = ['tenant_id', 'tournament_id', 'name', 'squad_id', 'age_class_id'];

    protected static function booted(): void
    {
        static::saving(function (TournamentTeam $team): void {
            if ($team->age_class_id !== null && ! AgeClass::query()
                ->whereKey($team->age_class_id)
                ->where('tenant_id', $team->tenant_id)
                ->exists()) {
                throw ValidationException::withMessages(['age_class_id' => 'Kelompok usia harus berasal dari tenant yang sama.']);
            }

            if ($team->squad_id !== null && ! Squad::query()
                ->whereKey($team->squad_id)
                ->where('tenant_id', $team->tenant_id)
                ->exists()) {
                throw ValidationException::withMessages(['squad_id' => 'Tim asal harus berasal dari tenant yang sama.']);
            }

            if ($team->age_class_id === null && $team->squad_id !== null) {
                $team->age_class_id = Squad::query()
                    ->whereKey($team->squad_id)
                    ->where('tenant_id', $team->tenant_id)
                    ->value('age_class_id');
            }

            if ($team->exists && $team->isDirty(['name', 'squad_id', 'age_class_id']) && $team->competitionEntries()->exists()) {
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

    public function ageClass(): BelongsTo
    {
        return $this->belongsTo(AgeClass::class);
    }

    public function resolvedAgeClass(): ?AgeClass
    {
        if ($this->age_class_id !== null) {
            $this->loadMissing('ageClass');
            $ageClass = $this->ageClass;

            return $ageClass instanceof AgeClass ? $ageClass : null;
        }

        if ($this->squad_id !== null) {
            $this->loadMissing('squad.ageClass');
            $squad = $this->squad;
            $ageClass = $squad instanceof Squad ? $squad->ageClass : null;

            return $ageClass instanceof AgeClass ? $ageClass : null;
        }

        return null;
    }

    public function resolvedAge(): ?int
    {
        return $this->resolvedAgeClass()?->age;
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
