<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class LtsPermission extends Model
{
    use HasFactory;
    use HasUuids;

    protected $table = 'lts_permissions';

    protected $fillable = ['key', 'label', 'permission_group', 'description'];

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(LtsRole::class, 'lts_role_permissions', 'lts_permission_id', 'lts_role_id')
            ->using(LtsRolePermission::class)
            ->withTimestamps('created_at', false);
    }
}
