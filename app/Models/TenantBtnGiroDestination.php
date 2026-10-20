<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TenantBtnGiroDestination extends Model
{
    use HasUuids;

    protected $fillable = [
        'tenant_id',
        'bank_identifier',
        'account_number_encrypted',
        'account_number_last4',
        'account_name_encrypted',
        'version',
        'updated_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'account_number_encrypted' => 'encrypted',
            'account_name_encrypted' => 'encrypted',
            'version' => 'integer',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return HasMany<TenantBtnGiroDestinationVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(TenantBtnGiroDestinationVersion::class, 'tenant_btn_giro_destination_id')->orderBy('version');
    }

    public function maskedAccountNumber(): ?string
    {
        if (! filled($this->account_number_last4)) {
            return null;
        }

        return '••••' . $this->account_number_last4;
    }
}
