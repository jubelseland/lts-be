<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinancePayment extends Model
{
    /** @use HasFactory<\Database\Factories\FinancePaymentFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = [
        'tenant_id', 'finance_bill_id', 'payment_attempt_id', 'amount_paid', 'fee_amount', 'paid_at', 'settled_at',
        'deployment_mode', 'deployment_mode_version', 'merchant_owner_type', 'merchant_owner_tenant_id', 'merchant_owner_key', 'recipient_route', 'destination_version',
    ];

    protected $casts = ['amount_paid' => 'decimal:2', 'fee_amount' => 'decimal:2', 'paid_at' => 'datetime', 'settled_at' => 'datetime', 'deployment_mode_version' => 'integer', 'destination_version' => 'integer'];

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

    /** @return BelongsTo<FinancePaymentAttempt, $this> */
    public function paymentAttempt(): BelongsTo
    {
        return $this->belongsTo(FinancePaymentAttempt::class);
    }
}
