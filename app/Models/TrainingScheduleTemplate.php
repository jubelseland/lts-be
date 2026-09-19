<?php

namespace App\Models;

use App\Models\Concerns\ManagesRichEditorAttachments;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrainingScheduleTemplate extends Model
{
    use HasFactory;
    use HasUuids;
    use ManagesRichEditorAttachments;

    protected $fillable = ['tenant_id', 'training_period_id', 'squad_id', 'tournament_team_id', 'coach_profile_id', 'day_of_week', 'start_time', 'end_time', 'starts_on', 'ends_on', 'location', 'training_focus', 'training_focus_description', 'is_active'];

    protected $casts = ['day_of_week' => 'integer', 'starts_on' => 'date', 'ends_on' => 'date', 'is_active' => 'boolean'];

    /** @return list<string> */
    protected static function richEditorAttachmentAttributes(): array
    {
        return ['training_focus_description'];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function trainingPeriod(): BelongsTo
    {
        return $this->belongsTo(TrainingPeriod::class);
    }

    public function squad(): BelongsTo
    {
        return $this->belongsTo(Squad::class);
    }

    public function tournamentTeam(): BelongsTo
    {
        return $this->belongsTo(TournamentTeam::class);
    }

    public function coachProfile(): BelongsTo
    {
        return $this->belongsTo(CoachProfile::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(TrainingSession::class, 'schedule_template_id');
    }

    public function isSquadSchedule(): bool
    {
        return $this->squad_id !== null;
    }

    public function isTournamentSchedule(): bool
    {
        return $this->tournament_team_id !== null;
    }

    public function coversDate(CarbonInterface $date): bool
    {
        return $date->betweenIncluded($this->starts_on, $this->ends_on);
    }
}
