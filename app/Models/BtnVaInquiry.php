<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BtnVaInquiry extends Model
{
    use HasUuids;

    protected $fillable = [
        'merchant_owner_type', 'merchant_owner_key', 'deployment_mode', 'deployment_mode_version',
        'tenant_id', 'btn_va_lifecycle_account_id', 'finance_bill_id', 'finance_payment_attempt_id',
        'btn_payment_event_id', 'partner_service_id', 'customer_no', 'virtual_account_no', 'trx_id',
        'inquiry_request_id', 'payment_request_id', 'request_fingerprint',
    ];

    protected function casts(): array
    {
        return ['deployment_mode_version' => 'integer'];
    }

    /** @return BelongsTo<BtnVirtualAccount, $this> */
    public function virtualAccount(): BelongsTo
    {
        return $this->belongsTo(BtnVirtualAccount::class, 'btn_va_lifecycle_account_id');
    }

    /** @return BelongsTo<BtnPaymentEvent, $this> */
    public function paymentEvent(): BelongsTo
    {
        return $this->belongsTo(BtnPaymentEvent::class, 'btn_payment_event_id');
    }
}
