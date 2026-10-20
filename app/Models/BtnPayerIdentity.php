<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BtnPayerIdentity extends Model
{
    use HasUuids;

    protected $table = 'btn_payer_identities';

    protected $fillable = ['canonical_identity_id', 'payer_type', 'payer_id', 'customer_no'];

    /** @return BelongsTo<CanonicalIdentity, $this> */
    public function canonicalIdentity(): BelongsTo
    {
        return $this->belongsTo(CanonicalIdentity::class);
    }

    /** @return HasMany<BtnVirtualAccount, $this> */
    public function virtualAccounts(): HasMany
    {
        return $this->hasMany(BtnVirtualAccount::class, 'btn_payer_identity_id');
    }

    /** @return HasMany<BtnVaOperation, $this> */
    public function operations(): HasMany
    {
        return $this->hasMany(BtnVaOperation::class, 'btn_payer_identity_id');
    }
}
