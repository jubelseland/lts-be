<?php

namespace App\Http\Resources;

use App\Models\StudentSquadMembership;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StudentSquadMembership */
class StudentSquadMembershipResource extends JsonResource
{
    use FormatsResourceDate;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'tenant_id' => (string) $this->tenant_id,
            'student_id' => (string) $this->student_id,
            'squad_id' => (string) $this->squad_id,
            'starts_at' => $this->formatDate($this->starts_at),
            'ends_at' => $this->formatDate($this->ends_at),
            'status' => StudentValueLabel::status($this->status),
            'status_code' => $this->status,
            'source' => StudentValueLabel::source($this->source),
            'source_code' => $this->source,
            'notes' => $this->notes,
            'student' => StudentResource::make($this->whenLoaded('student')),
            'squad' => SquadResource::make($this->whenLoaded('squad')),
        ];
    }
}
