<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InjuryReferral extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['tenant_id', 'injury_id', 'health_partner_id', 'referral_date', 'status', 'referred_by', 'document_path', 'follow_up_notes'];

    protected $casts = ['referral_date' => 'date'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function injury(): BelongsTo
    {
        return $this->belongsTo(Injury::class);
    }

    public function healthPartner(): BelongsTo
    {
        return $this->belongsTo(HealthPartner::class);
    }

    public function referredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_by');
    }
}
