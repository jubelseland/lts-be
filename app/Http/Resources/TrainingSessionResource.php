<?php

namespace App\Http\Resources;

use App\Models\TrainingSession;
use App\Support\RichEditorStorage;
use App\Support\StudentValueLabel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TrainingSession */
class TrainingSessionResource extends JsonResource
{
    use FormatsResourceDate;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'tenant_id' => (string) $this->tenant_id,
            'schedule_template_id' => $this->schedule_template_id !== null ? (string) $this->schedule_template_id : null,
            'training_period_id' => $this->training_period_id === null ? null : (string) $this->training_period_id,
            'squad_id' => $this->squad_id === null ? null : (string) $this->squad_id,
            'tournament_team_id' => $this->tournament_team_id === null ? null : (string) $this->tournament_team_id,
            'coach_profile_id' => $this->coach_profile_id !== null ? (string) $this->coach_profile_id : null,
            'session_date' => $this->formatDate($this->session_date),
            'start_time' => $this->formatTime($this->start_time),
            'end_time' => $this->formatTime($this->end_time),
            'location' => $this->location,
            'training_focus' => $this->training_focus,
            'training_focus_description' => RichEditorStorage::contentForApi($this->training_focus_description),
            'status' => StudentValueLabel::status($this->status),
            'status_code' => $this->status,
            'notes' => $this->notes,
            'squad' => SquadResource::make($this->whenLoaded('squad')),
            'coach_profile' => CoachProfileResource::make($this->whenLoaded('coachProfile')),
        ];
    }
}
