<?php

namespace App\Http\Resources;

use App\Models\StudentGuardian;
use App\Support\StudentValueLabel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StudentGuardian */
class StudentGuardianResource extends JsonResource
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
            'student_id' => (string) $this->student_id,
            'name' => $this->name,
            'relation' => StudentValueLabel::guardianRelation($this->relation),
            'relation_code' => $this->relation,
            'occupation' => $this->occupation,
            'phone' => $this->phone,
            'email' => $this->email,
            'address' => $this->address,
            'is_primary_contact' => $this->is_primary_contact,
            'is_emergency_contact' => $this->is_emergency_contact,
            'notes' => $this->notes,
        ];
    }
}
