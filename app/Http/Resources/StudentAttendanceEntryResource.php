<?php

namespace App\Http\Resources;

use App\Models\StudentAttendanceEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StudentAttendanceEntry */
class StudentAttendanceEntryResource extends JsonResource
{
    use FormatsResourceDate;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'tenant_id' => (string) $this->tenant_id,
            'training_session_id' => (string) $this->training_session_id,
            'student_id' => (string) $this->student_id,
            'status' => $this->status,
            'source' => StudentValueLabel::source($this->source),
            'source_code' => $this->source,
            'checked_at' => $this->formatDateTime($this->checked_at, $request),
            'recorded_by' => (string) $this->recorded_by,
            'notes' => $this->notes,
            'check_in_latitude' => $this->check_in_latitude,
            'check_in_longitude' => $this->check_in_longitude,
            'check_in_distance_meters' => $this->check_in_distance_meters,
            'check_in_radius_snapshot' => $this->check_in_radius_snapshot,
            'check_in_selfie_path' => $this->check_in_selfie_path,
            'student' => $this->when($this->relationLoaded('student'), function (): ?array {
                $student = $this->student;

                if ($student === null) {
                    return null;
                }

                return [
                    'id' => (string) $student->id,
                    'name' => $student->name,
                ];
            }),
            'training_session' => TrainingSessionResource::make($this->whenLoaded('trainingSession')),
        ];
    }
}
