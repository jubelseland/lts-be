<?php

namespace App\Models;

use App\Enums\PhoneClaimStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IdentityPhone extends Model
{
    /** @use HasFactory<\Database\Factories\IdentityPhoneFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = [
        'canonical_identity_id',
        'phone_e164',
        'original_input',
        'region',
        'claim_status',
        'is_primary',
    ];

    protected function casts(): array
    {
        return [
            'claim_status' => PhoneClaimStatus::class,
            'is_primary' => 'boolean',
        ];
    }

    /** @return BelongsTo<CanonicalIdentity, $this> */
    public function canonicalIdentity(): BelongsTo
    {
        return $this->belongsTo(CanonicalIdentity::class);
    }
}
