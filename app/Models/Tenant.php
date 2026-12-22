<?php

namespace App\Models;

use App\Enums\PaymentFeePurpose;
use App\Jobs\DeleteTenantLogo;
use App\Models\Concerns\SyncsPhoneRegistry;
use App\Models\Scopes\OperationalTenantScope;
use App\Services\LtsZoneResolver;
use Illuminate\Database\Eloquent\Builder;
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
        'main_province_code',
        'main_province',
        'main_regency_code',
        'main_city',
        'main_district_code',
        'main_district',
        'main_village_code',
        'main_village',
        'main_postal_code',
        'lts_zone_id',
        'phone',
        'email',
        'logo_path',
        'external_url',
        'is_landing_only',
        'status',
        'min_withdrawal_amount',
        'reserve_amount',
        'auto_withdrawal_enabled',
        'auto_withdrawal_interval_days',
    ];

    protected function casts(): array
    {
        return [
            'admin_contacts' => 'array',
            'founded_at' => 'date:Y-m-d',
            'min_withdrawal_amount' => 'integer',
            'reserve_amount' => 'integer',
            'auto_withdrawal_enabled' => 'boolean',
            'auto_withdrawal_interval_days' => 'integer',
            'is_landing_only' => 'boolean',
        ];
    }

    protected ?string $oldLogoPathPendingDeletion = null;

    protected static function booted(): void
    {
        static::addGlobalScope(new OperationalTenantScope);

        static::created(function (Tenant $tenant): void {
            if ($tenant->is_landing_only) {
                return;
            }

            if (Schema::hasTable('payment_methods') && Schema::hasTable('platform_payment_methods')) {
                PlatformPaymentMethod::syncTenant((string) $tenant->id);
            }
        });

        static::saving(function (Tenant $tenant): void {
            if ($tenant->isDirty('main_regency_code')) {
                $tenant->lts_zone_id = filled($tenant->main_regency_code) && Schema::hasTable('lts_zones')
                    ? app(LtsZoneResolver::class)->resolveForRegency((string) $tenant->main_regency_code)?->getKey()
                    : null;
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

    /**
     * Every tenant including showcase-only SSBs, for the landing page and its CMS only.
     *
     * @return Builder<Tenant>
     */
    public static function withLandingOnly(): Builder
    {
        return static::query()->withoutGlobalScope(OperationalTenantScope::class);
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

    /** @return HasMany<TournamentTeam, $this> */
    public function tournamentTeams(): HasMany
    {
        return $this->hasMany(TournamentTeam::class);
    }

    /** @return HasMany<TenantReview, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(TenantReview::class);
    }

    public function studentGuardians(): HasMany
    {
        return $this->hasMany(StudentGuardian::class);
    }

    /** @return HasOne<TenantSubscription, $this> */
    public function subscription(): HasOne
    {
        return $this->hasOne(TenantSubscription::class);
    }

    /** @return HasOne<PaymentFeePolicy, $this> */
    public function studentBillFeePolicy(): HasOne
    {
        return $this->hasOne(PaymentFeePolicy::class)->where('purpose', PaymentFeePurpose::StudentBill->value);
    }

    public function settings(): HasOne
    {
        return $this->hasOne(TenantSetting::class);
    }

    public function cmsProfile(): HasOne
    {
        return $this->hasOne(TenantCmsProfile::class);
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

    /** @return HasMany<Gallery, $this> */
    public function galleries(): HasMany
    {
        return $this->hasMany(Gallery::class);
    }

    /** @return BelongsTo<LtsZone, $this> */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(LtsZone::class, 'lts_zone_id');
    }

    public function resolvedZone(): ?LtsZone
    {
        if (filled($this->main_regency_code)) {
            return app(LtsZoneResolver::class)->resolveForRegency((string) $this->main_regency_code);
        }

        if (filled($this->lts_zone_id)) {
            return $this->zone()
                ->where('is_active', true)
                ->whereHas('region', fn (Builder $query): Builder => $query->where('is_active', true))
                ->with('region')
                ->first();
        }

        return null;
    }

    public function isEligibleForCompetition(Competition $competition): bool
    {
        if ($competition->lts_zone_id === null) {
            return true;
        }

        $zone = $this->resolvedZone();

        return $zone instanceof LtsZone
            && (string) $zone->getKey() === (string) $competition->lts_zone_id;
    }

    public function roles(): HasMany
    {
        return $this->hasMany(Role::class);
    }
}
