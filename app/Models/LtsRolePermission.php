<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\Pivot;

class LtsRolePermission extends Pivot
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'lts_role_permissions';

    protected $fillable = ['lts_role_id', 'lts_permission_id', 'created_at'];

    public function getUpdatedAtColumn(): ?string
    {
        return null;
    }
}
