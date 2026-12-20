<?php

namespace App\Models;

use App\Models\Concerns\ReceivesOperatorPush;
use App\Support\EmailNormalizer;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class PlatformUser extends Authenticatable implements FilamentUser
{
    use HasApiTokens;

    /** @use HasFactory<\Database\Factories\PlatformUserFactory> */
    use HasFactory;

    use HasUuids;
    use Notifiable;

    use ReceivesOperatorPush;

    protected $table = 'platform_users';

    protected $fillable = ['name', 'email', 'password', 'is_active', 'last_login_at'];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = ['is_active' => 'boolean', 'last_login_at' => 'datetime', 'password' => 'hashed'];

    public function setEmailAttribute(mixed $value): void
    {
        $this->attributes['email'] = EmailNormalizer::normalize($value);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active;
    }

    /** @return MorphMany<PlatformDatabaseNotification, $this> */
    public function notifications(): MorphMany
    {
        return $this->morphMany(PlatformDatabaseNotification::class, 'notifiable')->latest();
    }

    public function canManageDeployment(): bool
    {
        return $this->is_active;
    }
}
