<?php

namespace App\Models;

use App\Models\Concerns\ReceivesOperatorPush;
use App\Support\EmailNormalizer;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;

class LtsUser extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<\Database\Factories\LtsUserFactory> */
    use HasFactory;

    use HasUuids;
    use Notifiable;

    use ReceivesOperatorPush;

    protected $table = 'lts_users';

    protected $fillable = ['name', 'email', 'password', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = ['is_active' => 'boolean', 'password' => 'hashed'];

    /** @var list<string>|null */
    protected ?array $ltsPermissionNamesCache = null;

    public function setEmailAttribute(mixed $value): void
    {
        $this->attributes['email'] = EmailNormalizer::normalize($value);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'lts' && $this->is_active;
    }

    /** @return MorphMany<LtsDatabaseNotification, $this> */
    public function notifications(): MorphMany
    {
        return $this->morphMany(LtsDatabaseNotification::class, 'notifiable')->latest();
    }

    /** @return HasMany<LtsTenantActionAudit, $this> */
    public function tenantActionAudits(): HasMany
    {
        return $this->hasMany(LtsTenantActionAudit::class, 'actor_lts_user_id');
    }

    /** @return BelongsToMany<LtsRole, $this, LtsUserRole, 'pivot'> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(LtsRole::class, 'lts_user_roles', 'lts_user_id', 'lts_role_id')
            ->using(LtsUserRole::class)
            ->withTimestamps('created_at', false);
    }

    public function hasRole(string $role): bool
    {
        $this->loadMissing('roles');

        return $this->getRelation('roles')->contains('key', $role);
    }

    public function hasAnyRole(string ...$roles): bool
    {
        $this->loadMissing('roles');

        return $this->getRelation('roles')->pluck('key')->intersect($roles)->isNotEmpty();
    }

    public function hasPermission(string $permission): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->hasRole('superadmin')) {
            return true;
        }

        return in_array($permission, $this->permissionNames(), true);
    }

    public function hasAnyPermission(string ...$permissions): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->hasRole('superadmin')) {
            return true;
        }

        return array_intersect($permissions, $this->permissionNames()) !== [];
    }

    /** @return list<string> */
    public function permissionNames(): array
    {
        if ($this->ltsPermissionNamesCache !== null) {
            return $this->ltsPermissionNamesCache;
        }

        if ($this->relationLoaded('roles')) {
            $roles = $this->getRelation('roles');
            $roles->loadMissing('permissions');
            $permissions = $roles->flatMap(fn (LtsRole $role): Collection => $role->permissions->pluck('key'));
        } else {
            $permissions = $this->roles()->with('permissions')->get()->flatMap(
                fn (LtsRole $role): Collection => $role->permissions->pluck('key'),
            );
        }

        return $this->ltsPermissionNamesCache = $permissions->unique()->values()->all();
    }

    public function forgetLtsPermissionCache(): void
    {
        $this->ltsPermissionNamesCache = null;

        if ($this->relationLoaded('roles')) {
            $this->unsetRelation('roles');
        }
    }

    /** @return HasMany<MatchResult, $this> */
    public function confirmedMatchResults(): HasMany
    {
        return $this->hasMany(MatchResult::class, 'confirmed_by_lts_user_id');
    }

    /** @return HasMany<MatchResult, $this> */
    public function reopenedMatchResults(): HasMany
    {
        return $this->hasMany(MatchResult::class, 'reopened_by_lts_user_id');
    }
}
