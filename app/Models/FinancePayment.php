<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinancePayment extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['tenant_id', 'finance_bill_id', 'payment_attempt_id', 'amount_paid', 'fee_amount', 'paid_at', 'settled_at'];

    protected $casts = ['amount_paid' => 'decimal:2', 'fee_amount' => 'decimal:2', 'paid_at' => 'datetime', 'settled_at' => 'datetime'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function financeBill(): BelongsTo
    {
        return $this->belongsTo(FinanceBill::class);
    }

    public function paymentAttempt(): BelongsTo
    {
        return $this->belongsTo(FinancePaymentAttempt::class);
    }
}
