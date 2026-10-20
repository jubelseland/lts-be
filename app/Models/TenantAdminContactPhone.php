<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantAdminContactPhone extends Model
{
    use HasUuids;

    protected $primaryKey = 'contact_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['contact_id', 'tenant_id', 'canonical_identity_id', 'phone_e164', 'removed_at'];

    protected function casts(): array
    {
        return ['removed_at' => 'datetime'];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<CanonicalIdentity, $this> */
    public function canonicalIdentity(): BelongsTo
    {
        return $this->belongsTo(CanonicalIdentity::class);
    }
}
