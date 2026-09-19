<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'tenant_id' => $this->tenant_id === null ? null : (string) $this->tenant_id,
            'username' => $this->username,
            'email' => $this->email,
            'roles' => $this->roleNames(),
            'is_active' => $this->is_active,
            'student' => StudentResource::make($this->whenLoaded('student')),
        ];
    }
}
