<?php

namespace App\Models;

use App\Models\Concerns\HasTranslatedAttributes;
use App\Models\Concerns\ManagesRichEditorAttachments;
use Guava\Calendar\Contracts\Eventable;
use Guava\Calendar\ValueObjects\CalendarEvent as CalendarEventValueObject;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class TrainingSession extends Model implements Eventable
{
    use HasFactory;
    use HasTranslatedAttributes;
    use HasUuids;
    use ManagesRichEditorAttachments;

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = ['tenant_id', 'schedule_template_id', 'training_period_id', 'squad_id', 'tournament_team_id', 'coach_profile_id', 'session_date', 'start_time', 'end_time', 'location', 'training_focus', 'training_focus_id', 'training_focus_description', 'training_focus_description_id', 'status', 'attendance_opened_at', 'attendance_opened_by', 'attendance_closed_at', 'attendance_qr_code', 'notes', 'notes_id'];

    protected $casts = ['training_focus' => 'array', 'training_focus_description' => 'array', 'notes' => 'array', 'session_date' => 'date', 'attendance_opened_at' => 'datetime', 'attendance_closed_at' => 'datetime'];

    /** @return list<string> */
    protected static function richEditorAttachmentAttributes(): array
    {
        return ['training_focus_description'];
    }

    /** @return array<string, string> */
    protected static function translatedAttributeFormats(): array
    {
        return ['training_focus_description' => 'html'];
    }

    /** @param string|array{id?: string|null, en?: string|null}|null $value */
    public function setTrainingFocusAttribute(string | array | null $value): void
    {
        $this->setTranslatedAttribute('training_focus', $value);
    }

    public function getTrainingFocusIdAttribute(): ?string
    {
        return $this->translated('training_focus');
    }

    public function setTrainingFocusIdAttribute(?string $value): void
    {
        $this->setTranslatedAttribute('training_focus', $value);
    }

    /** @param string|array{id?: string|null, en?: string|null}|null $value */
    public function setTrainingFocusDescriptionAttribute(string | array | null $value): void
    {
        $this->setTranslatedAttribute('training_focus_description', $value);
    }

    public function getTrainingFocusDescriptionIdAttribute(): ?string
    {
        return $this->translated('training_focus_description');
    }

    public function setTrainingFocusDescriptionIdAttribute(?string $value): void
    {
        $this->setTranslatedAttribute('training_focus_description', $value);
    }

    /** @param string|array{id?: string|null, en?: string|null}|null $value */
    public function setNotesAttribute(string | array | null $value): void
    {
        $this->setTranslatedAttribute('notes', $value);
    }

    public function getNotesIdAttribute(): ?string
    {
        return $this->translated('notes');
    }

    public function setNotesIdAttribute(?string $value): void
    {
        $this->setTranslatedAttribute('notes', $value);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function trainingPeriod(): BelongsTo
    {
        return $this->belongsTo(TrainingPeriod::class);
    }

    public function scheduleTemplate(): BelongsTo
    {
        return $this->belongsTo(TrainingScheduleTemplate::class, 'schedule_template_id');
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

    public function attendanceOpenedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'attendance_opened_by');
    }

    public function studentAttendanceEntries(): HasMany
    {
        return $this->hasMany(StudentAttendanceEntry::class);
    }

    public function coachAttendanceEntries(): HasMany
    {
        return $this->hasMany(CoachAttendanceEntry::class);
    }

    public function toCalendarEvent(): CalendarEventValueObject
    {
        $start = Carbon::parse($this->session_date->toDateString())->startOfDay();
        $end = $start->copy();
        $color = match (true) {
            $this->status === self::STATUS_CANCELLED => '#c33d4f',
            $this->status === self::STATUS_COMPLETED => '#16805b',
            $this->attendance_closed_at !== null => '#6b7280',
            $this->attendance_opened_at !== null => '#d97706',
            default => '#2563eb',
        };
        $startTime = substr((string) $this->start_time, 0, 5);
        $endTime = substr((string) $this->end_time, 0, 5);
        $attendanceLabel = match ($this->attendanceStatus()) {
            'open' => 'Absensi dibuka',
            'closed' => 'Absensi ditutup',
            default => null,
        };
        $title = sprintf('%s - %s%s', $startTime, $endTime, $attendanceLabel === null ? '' : ' · ' . $attendanceLabel);

        return CalendarEventValueObject::make($this)
            ->title($title)
            ->start($start)
            ->end($end)
            ->allDay()
            ->backgroundColor($color)
            ->textColor('#ffffff')
            ->extendedProp('trainingFocus', $this->training_focus_id)
            ->extendedProp('attendanceStatus', $this->attendanceStatus())
            ->classNames([
                'ssb-training-session-event',
                'is-' . $this->status,
                'is-attendance-' . $this->attendanceStatus(),
            ])
            ->action('edit')
            ->editable(false);
    }

    public function attendanceStatus(): string
    {
        return match (true) {
            $this->attendance_closed_at !== null => 'closed',
            $this->attendance_opened_at !== null => 'open',
            default => 'not_open',
        };
    }
}
