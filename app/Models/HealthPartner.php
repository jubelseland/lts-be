<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HealthPartner extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['tenant_id', 'name', 'facility_type', 'phone', 'address', 'operating_hours', 'is_active', 'notes'];

    protected $casts = ['is_active' => 'boolean'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function injuryReferrals(): HasMany
    {
        return $this->hasMany(InjuryReferral::class);
    }
}
