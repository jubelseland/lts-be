<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use LogicException;

class LtsRole extends Model
{
    use HasFactory;
    use HasUuids;

    protected $table = 'lts_roles';

    protected $fillable = ['key', 'name', 'description', 'is_system'];

    protected $casts = ['is_system' => 'boolean'];

    protected static function booted(): void
    {
        static::updating(function (LtsRole $role): void {
            if ($role->isDirty('key')) {
                throw new LogicException('LTS role machine keys cannot be changed after creation.');
            }
        });

        static::deleting(function (LtsRole $role): void {
            if ($role->key === 'superadmin' || $role->is_system) {
                throw new LogicException('System LTS roles cannot be deleted.');
            }

            if ($role->users()->exists()) {
                throw new LogicException('Remove all assigned LTS users before deleting this role.');
            }

            $role->permissions()->detach();
        });
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(LtsUser::class, 'lts_user_roles', 'lts_role_id', 'lts_user_id')
            ->using(LtsUserRole::class)
            ->withTimestamps('created_at', false);
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(LtsPermission::class, 'lts_role_permissions', 'lts_role_id', 'lts_permission_id')
            ->using(LtsRolePermission::class)
            ->withTimestamps('created_at', false);
    }
}
