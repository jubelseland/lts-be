<?php

namespace App\Http\Resources;

use App\Models\Employee;
use App\Support\EmployeePhotoStorage;
use App\Support\StudentValueLabel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Employee */
class EmployeeResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'tenant_id' => (string) $this->tenant_id,
            'user_id' => $this->user_id === null ? null : (string) $this->user_id,
            'employee_number' => $this->employee_number,
            'full_name' => $this->full_name,
            'email' => $this->relationLoaded('user') ? $this->user?->email : null,
            'roles' => $this->whenLoaded('user', fn (): array => $this->user->roles->pluck('code')->values()->all()),
            'phone' => $this->phone,
            'address' => $this->address,
            'birth_date' => $this->birth_date?->format('Y-m-d'),
            'birth_place' => $this->birth_place,
            'gender' => StudentValueLabel::gender($this->gender),
            'religion' => StudentValueLabel::religion($this->religion),
            'join_date' => $this->join_date?->format('Y-m-d'),
            'employment_status' => StudentValueLabel::employmentStatus($this->employment_status),
            'is_active' => $this->is_active,
            'photo_path' => EmployeePhotoStorage::url($this->photo_path),
            'user' => UserResource::make($this->whenLoaded('user')),
            'coach_profile' => CoachProfileResource::make($this->whenLoaded('coachProfile')),
        ];
    }
}
