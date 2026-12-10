<?php

namespace App\Models;

use App\Enums\BtnVirtualAccountStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property BtnVirtualAccountStatus $status */
class BtnVirtualAccount extends Model
{
    use HasUuids;

    protected $table = 'btn_va_lifecycle_accounts';

    protected $fillable = [
        'tenant_id', 'btn_payer_identity_id', 'generation', 'phone_e164', 'virtual_account_no',
        'wire_virtual_account_no', 'partner_service_id', 'customer_no', 'trx_id',
        'virtual_account_name', 'total_amount', 'currency', 'virtual_account_trx_type',
        'expired_date', 'finance_bill_id', 'finance_payment_attempt_id', 'deployment_mode',
        'deployment_mode_version', 'merchant_owner_type', 'merchant_owner_tenant_id', 'merchant_owner_key',
        'recipient_route', 'current_account_no_encrypted', 'destination_version', 'status',
        'provider_created_at', 'provider_response_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:2',
            'generation' => 'integer',
            'deployment_mode_version' => 'integer',
            'destination_version' => 'integer',
            'status' => BtnVirtualAccountStatus::class,
            'provider_response_encrypted' => 'encrypted:array',
            'current_account_no_encrypted' => 'encrypted',
            'provider_created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<BtnPayerIdentity, $this> */
    public function payerIdentity(): BelongsTo
    {
        return $this->belongsTo(BtnPayerIdentity::class, 'btn_payer_identity_id');
    }

    /** @return BelongsTo<FinanceBill, $this> */
    public function financeBill(): BelongsTo
    {
        return $this->belongsTo(FinanceBill::class);
    }

    /** @return HasMany<BtnVaOperation, $this> */
    public function operations(): HasMany
    {
        return $this->hasMany(BtnVaOperation::class, 'btn_va_lifecycle_account_id');
    }
}
