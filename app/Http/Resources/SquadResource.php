<?php

namespace App\Http\Resources;

use App\Models\Squad;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Squad */
class SquadResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'tenant_id' => (string) $this->tenant_id,
            'age_class_id' => (string) $this->age_class_id,
            'name' => $this->name,
            'is_active' => $this->is_active,
            'active_members_count' => $this->whenNotNull($this->active_members_count),
            'coach_assignments' => CoachSquadAssignmentResource::collection($this->whenLoaded('coachAssignments')),
        ];
    }
}
