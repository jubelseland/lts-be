<?php

namespace App\Http\Resources;

use App\Models\Student;
use App\Support\StudentPhotoStorage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Student */
class StudentTeamMemberResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'name' => $this->name,
            'photo_path' => StudentPhotoStorage::url($this->photo_path),
        ];
    }
}
