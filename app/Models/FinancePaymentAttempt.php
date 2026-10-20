<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class FinancePaymentAttempt extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = [
        'tenant_id', 'finance_bill_id', 'payment_method_id', 'provider', 'external_reference', 'amount', 'status', 'expires_at', 'callback_payload',
        'deployment_mode', 'deployment_mode_version', 'merchant_owner_type', 'merchant_owner_tenant_id', 'merchant_owner_key', 'recipient_route', 'destination_version',
    ];

    protected $casts = ['amount' => 'decimal:2', 'expires_at' => 'datetime', 'callback_payload' => 'array', 'deployment_mode_version' => 'integer', 'destination_version' => 'integer'];

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<FinanceBill, $this> */
    public function financeBill(): BelongsTo
    {
        return $this->belongsTo(FinanceBill::class);
    }

    /** @return BelongsTo<PaymentMethod, $this> */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    /** @return HasOne<FinancePayment, $this> */
    public function payment(): HasOne
    {
        return $this->hasOne(FinancePayment::class, 'payment_attempt_id');
    }
}
