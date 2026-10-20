<?php

namespace App\Models;

use App\Jobs\DeleteTenantLogo;
use App\Models\Concerns\SyncsPhoneRegistry;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Schema;

class Tenant extends Model
{
    use HasFactory;
    use HasUuids;
    use SyncsPhoneRegistry;

    protected $fillable = [
        'name',
        'slug',
        'academy_code',
        'owner_name',
        'founded_at',
        'short_name',
        'official_nickname',
        'description',
        'admin_contacts',
        'address',
        'main_address',
        'main_province',
        'main_city',
        'main_district',
        'main_postal_code',
        'phone',
        'email',
        'logo_path',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'admin_contacts' => 'array',
            'founded_at' => 'date:Y-m-d',
        ];
    }

    protected ?string $oldLogoPathPendingDeletion = null;

    protected static function booted(): void
    {
        static::created(function (Tenant $tenant): void {
            if (Schema::hasTable('payment_methods')) {
                PaymentMethod::seedDefaultsForTenant((string) $tenant->id);
            }
        });

        static::updating(function (Tenant $tenant): void {
            if ($tenant->isDirty('logo_path')) {
                $tenant->oldLogoPathPendingDeletion = $tenant->getRawOriginal('logo_path');
            }
        });

        static::updated(function (Tenant $tenant): void {
            if (filled($tenant->oldLogoPathPendingDeletion)) {
                DeleteTenantLogo::dispatch(
                    (string) $tenant->getKey(),
                    $tenant->oldLogoPathPendingDeletion,
                )->afterCommit();
            }
        });
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return BelongsTo<CanonicalIdentity, $this> */
    public function canonicalIdentity(): BelongsTo
    {
        return $this->belongsTo(CanonicalIdentity::class);
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    public function studentGuardians(): HasMany
    {
        return $this->hasMany(StudentGuardian::class);
    }

    public function settings(): HasOne
    {
        return $this->hasOne(TenantSetting::class);
    }

    /** @return HasOne<TenantBtnGiroDestination, $this> */
    public function btnGiroDestination(): HasOne
    {
        return $this->hasOne(TenantBtnGiroDestination::class);
    }

    public function location(): HasOne
    {
        return $this->hasOne(TenantLocation::class)->where('slot', 1);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(TenantLocation::class)->orderBy('slot');
    }

    public function attendanceSettings(): HasOne
    {
        return $this->hasOne(AttendanceSetting::class);
    }

    public function homeBanners(): HasMany
    {
        return $this->hasMany(HomeBanner::class);
    }

    public function roles(): HasMany
    {
        return $this->hasMany(Role::class);
    }
}
