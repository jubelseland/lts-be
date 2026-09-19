<?php

namespace App\Http\Resources;

use App\Models\CoachProfile;
use App\Models\Squad;
use App\Support\CoachPhotoStorage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CoachProfile */
class CoachProfileResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->resource->loadMissing('squads.ageClass');

        return [
            // 'id' => (string) $this->id,
            'tenant_id' => (string) $this->tenant_id,
            'employee_id' => (string) $this->employee_id,
            'license_number' => $this->license_number,
            'photo_path' => CoachPhotoStorage::url($this->photo_path),
            'teams' => $this->squads->map(fn (Squad $squad): array => [
                // 'id' => (string) $squad->id,
                'name' => $squad->name,
                // 'age_class_id' => $squad->age_class_id === null ? null : (string) $squad->age_class_id,
                'age_class' => $squad->ageClass === null ? null : [
                    // 'id' => (string) $squad->ageClass->id,
                    'name' => $squad->ageClass->name,
                    // 'age' => $squad->ageClass->age,
                ],
            ])->values()->all(),
            'employee' => EmployeeResource::make($this->whenLoaded('employee')),
        ];
    }
}
