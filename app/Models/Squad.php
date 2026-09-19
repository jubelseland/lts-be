<?php

namespace App\Models;

use App\Services\NameCodeGenerator;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Squad extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['tenant_id', 'age_class_id', 'name', 'code', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::creating(function (Squad $squad): void {
            if (! filled($squad->code)) {
                $squad->code = app(NameCodeGenerator::class)->generate(
                    static::class,
                    $squad->name,
                    $squad->tenant_id,
                    'code',
                    50,
                );
            }
        });

        static::deleting(function (Squad $squad): void {
            if ($squad->hasRelatedRecords()) {
                throw new LogicException($squad->deletionRestrictionMessage());
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function ageClass(): BelongsTo
    {
        return $this->belongsTo(AgeClass::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(StudentSquadMembership::class);
    }

    public function coachAssignments(): HasMany
    {
        return $this->hasMany(CoachSquadAssignment::class);
    }

    public function progressionRulesFrom(): HasMany
    {
        return $this->hasMany(SquadProgressionRule::class, 'from_squad_id');
    }

    public function progressionRulesTo(): HasMany
    {
        return $this->hasMany(SquadProgressionRule::class, 'to_squad_id');
    }

    public function scheduleTemplates(): HasMany
    {
        return $this->hasMany(TrainingScheduleTemplate::class);
    }

    public function trainingSessions(): HasMany
    {
        return $this->hasMany(TrainingSession::class);
    }

    public function tournamentTeams(): HasMany
    {
        return $this->hasMany(TournamentTeam::class);
    }

    public function billingRules(): HasMany
    {
        return $this->hasMany(BillingRule::class);
    }

    public function playerAchievements(): HasMany
    {
        return $this->hasMany(PlayerAchievement::class);
    }

    public function hasScheduleRecords(): bool
    {
        return $this->scheduleTemplates()->exists()
            || $this->trainingSessions()->exists();
    }

    public function hasRelatedRecords(): bool
    {
        return $this->hasScheduleRecords()
            || $this->memberships()->exists()
            || $this->coachAssignments()->exists()
            || $this->progressionRulesFrom()->exists()
            || $this->progressionRulesTo()->exists()
            || $this->tournamentTeams()->exists()
            || $this->billingRules()->exists()
            || $this->playerAchievements()->exists();
    }

    public function deletionRestrictionMessage(): string
    {
        return $this->hasScheduleRecords()
            ? 'Ada data jadwal, tim tidak dapat dihapus. Nonaktifkan tim.'
            : 'Ada data terkait, tim tidak dapat dihapus. Nonaktifkan tim.';
    }
}
