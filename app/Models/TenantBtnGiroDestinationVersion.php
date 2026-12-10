<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantBtnGiroDestinationVersion extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'tenant_btn_giro_destination_id',
        'tenant_id',
        'version',
        'account_number_encrypted',
        'account_number_last4',
        'account_name_encrypted',
        'changed_by_user_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'account_number_encrypted' => 'encrypted',
            'account_name_encrypted' => 'encrypted',
            'version' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<TenantBtnGiroDestination, $this> */
    public function destination(): BelongsTo
    {
        return $this->belongsTo(TenantBtnGiroDestination::class, 'tenant_btn_giro_destination_id');
    }
}
