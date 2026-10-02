<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use LogicException;

class Role extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['tenant_id', 'code', 'name', 'is_system'];

    protected $casts = ['is_system' => 'boolean'];

    protected static function booted(): void
    {
        static::deleting(function (Role $role): void {
            if ($role->is_system) {
                throw new LogicException('Peran sistem tidak dapat dihapus.');
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_roles')->using(UserRole::class)->withTimestamps('created_at', false);
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions')->using(RolePermission::class)->withTimestamps('created_at', false);
    }
}
