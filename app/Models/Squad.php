<?php

namespace App\Models;

use App\Services\NameCodeGenerator;
use Closure;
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
        return $this->relatedCount('schedule_templates_count', fn (): int => $this->scheduleTemplates()->count()) > 0
            || $this->relatedCount('training_sessions_count', fn (): int => $this->trainingSessions()->count()) > 0;
    }

    public function hasRelatedRecords(): bool
    {
        return $this->hasScheduleRecords()
            || $this->relatedCount('memberships_count', fn (): int => $this->memberships()->count()) > 0
            || $this->relatedCount('coach_assignments_count', fn (): int => $this->coachAssignments()->count()) > 0
            || $this->relatedCount('progression_rules_from_count', fn (): int => $this->progressionRulesFrom()->count()) > 0
            || $this->relatedCount('progression_rules_to_count', fn (): int => $this->progressionRulesTo()->count()) > 0
            || $this->relatedCount('tournament_teams_count', fn (): int => $this->tournamentTeams()->count()) > 0
            || $this->relatedCount('billing_rules_count', fn (): int => $this->billingRules()->count()) > 0
            || $this->relatedCount('player_achievements_count', fn (): int => $this->playerAchievements()->count()) > 0;
    }

    private function relatedCount(string $attribute, Closure $fallback): int
    {
        return array_key_exists($attribute, $this->getAttributes())
            ? (int) $this->getAttribute($attribute)
            : $fallback();
    }

    public function deletionRestrictionMessage(): string
    {
        return $this->hasScheduleRecords()
            ? 'Ada data jadwal, tim tidak dapat dihapus. Nonaktifkan tim.'
            : 'Ada data terkait, tim tidak dapat dihapus. Nonaktifkan tim.';
    }
}
