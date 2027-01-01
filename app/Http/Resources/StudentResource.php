<?php

namespace App\Http\Resources;

use App\Models\Student;
use App\Support\StudentAge;
use App\Support\StudentPhotoStorage;
use App\Support\StudentValueLabel;
use DateTimeInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Student
 */
class StudentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'tenant_id' => (string) $this->tenant_id,
            'user_id' => $this->user_id === null ? null : (string) $this->user_id,
            'nik' => $this->nik,
            'nationality' => Student::nationalityLabel($this->nationality),
            'nationality_code' => $this->nationality,
            'nisn' => $this->nisn,
            'origin_school' => $this->origin_school,
            'name' => $this->name,
            'birth_date' => $this->formatDate($this->birth_date),
            'birth_place' => $this->birth_place,
            'age' => StudentAge::fromBirthDate($this->birth_date),
            'religion' => StudentValueLabel::religion($this->religion),
            'religion_code' => $this->religion,
            'gender' => StudentValueLabel::gender($this->gender),
            'gender_code' => $this->gender,
            'address' => $this->address,
            'phone' => $this->phone,
            'username' => $this->relationLoaded('user') ? $this->user?->username : null,
            'email' => $this->relationLoaded('user') ? $this->user?->email : null,
            'photo_path' => StudentPhotoStorage::url($this->photo_path),
            'join_date' => $this->formatDate($this->join_date),
            'registration_status' => StudentValueLabel::registrationStatus($this->registration_status),
            'registration_status_code' => $this->registration_status,
            'player_status' => StudentValueLabel::playerStatus($this->player_status),
            'player_status_code' => $this->player_status,
            'guardians' => $this->when(
                $this->relationLoaded('guardians'),
                fn (): array => StudentGuardianResource::collection($this->guardians)->resolve(),
            ),
        ];
    }

    private function formatDate(mixed $date): ?string
    {
        if ($date === null) {
            return null;
        }

        if ($date instanceof DateTimeInterface) {
            return $date->format('Y-m-d');
        }

        return (string) $date;
    }
}
