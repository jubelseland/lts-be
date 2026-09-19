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

    protected $fillable = ['tenant_id', 'finance_bill_id', 'provider', 'channel', 'external_reference', 'idempotency_key', 'amount', 'status', 'expires_at', 'callback_payload'];

    protected $casts = ['amount' => 'decimal:2', 'expires_at' => 'datetime', 'callback_payload' => 'array'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function financeBill(): BelongsTo
    {
        return $this->belongsTo(FinanceBill::class);
    }

    public function payment(): HasOne
    {
        return $this->hasOne(FinancePayment::class, 'payment_attempt_id');
    }
}
