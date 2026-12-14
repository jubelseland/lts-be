<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LtsTenantActionAudit extends Model
{
    protected $fillable = [
        'actor_lts_user_id',
        'actor_platform_user_id',
        'tenant_id',
        'effective_user_id',
        'event',
        'subject_type',
        'subject_id',
        'http_method',
        'route_name',
        'path',
        'status_code',
        'properties',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'properties' => 'array',
            'occurred_at' => 'immutable_datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(LtsUser::class, 'actor_lts_user_id');
    }

    /** @return BelongsTo<PlatformUser, $this> */
    public function platformActor(): BelongsTo
    {
        return $this->belongsTo(PlatformUser::class, 'actor_platform_user_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function effectiveUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'effective_user_id');
    }
}
