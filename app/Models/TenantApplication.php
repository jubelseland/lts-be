<?php

namespace App\Models;

use App\Support\EmailNormalizer;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantApplication extends Model
{
    use HasUuids;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'tenant_id',
        'academy_name',
        'subdomain',
        'contact_name',
        'email',
        'phone',
        'province',
        'province_code',
        'city',
        'regency_code',
        'district_code',
        'district',
        'village_code',
        'village',
        'postal_code',
        'address',
        'website',
        'message',
        'privacy_consent_at',
        'status',
        'review_note',
        'reviewed_by',
        'reviewed_by_platform_user_id',
        'reviewed_at',
        'subscription_plan_id',
        'month_count',
    ];

    protected function casts(): array
    {
        return [
            'privacy_consent_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'month_count' => 'integer',
        ];
    }

    public function setEmailAttribute(mixed $value): void
    {
        $this->attributes['email'] = EmailNormalizer::normalize($value);
    }

    /** @return BelongsTo<LtsUser, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(LtsUser::class, 'reviewed_by');
    }

    /** @return BelongsTo<PlatformUser, $this> */
    public function platformReviewer(): BelongsTo
    {
        return $this->belongsTo(PlatformUser::class, 'reviewed_by_platform_user_id');
    }

    /** An application is reviewed either from the LTS panel or from the platform panel. */
    public function reviewerName(): ?string
    {
        return $this->reviewer->name ?? $this->platformReviewer?->name;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<SubscriptionPlan, $this> */
    public function subscriptionPlan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class);
    }
}
