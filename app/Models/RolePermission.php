<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\Pivot;

class RolePermission extends Pivot
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'role_permissions';

    protected $fillable = ['role_id', 'permission_id', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];

    public function getUpdatedAtColumn(): ?string
    {
        return null;
    }
}
