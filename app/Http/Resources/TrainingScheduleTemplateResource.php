<?php

namespace App\Http\Resources;

use App\Models\TrainingScheduleTemplate;
use App\Support\RichEditorStorage;
use App\Support\StudentValueLabel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TrainingScheduleTemplate */
class TrainingScheduleTemplateResource extends JsonResource
{
    use FormatsResourceDate;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'tenant_id' => (string) $this->tenant_id,
            'training_period_id' => $this->training_period_id === null ? null : (string) $this->training_period_id,
            'squad_id' => $this->squad_id === null ? null : (string) $this->squad_id,
            'tournament_team_id' => $this->tournament_team_id === null ? null : (string) $this->tournament_team_id,
            'coach_profile_id' => $this->coach_profile_id === null ? null : (string) $this->coach_profile_id,
            'day_of_week' => StudentValueLabel::dayOfWeek($this->day_of_week),
            'day_of_week_code' => $this->day_of_week,
            'start_time' => $this->formatTime($this->start_time),
            'end_time' => $this->formatTime($this->end_time),
            'location' => $this->location,
            'training_focus' => $this->training_focus,
            'training_focus_description' => RichEditorStorage::contentForApi($this->training_focus_description),
            'starts_on' => $this->formatDate($this->starts_on),
            'ends_on' => $this->formatDate($this->ends_on),
            'is_active' => $this->is_active,
            'squad' => SquadResource::make($this->whenLoaded('squad')),
            'coach_profile' => CoachProfileResource::make($this->whenLoaded('coachProfile')),
            'training_period' => TrainingPeriodResource::make($this->whenLoaded('trainingPeriod')),
        ];
    }
}
