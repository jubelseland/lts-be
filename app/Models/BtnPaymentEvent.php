<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** @property array<string, mixed>|null $safe_callback_metadata */
class BtnPaymentEvent extends Model
{
    use HasUuids;

    protected $fillable = [
        'provider', 'merchant_owner_type', 'merchant_owner_key', 'deployment_mode', 'deployment_mode_version',
        'tenant_id', 'btn_va_lifecycle_account_id', 'finance_bill_id', 'finance_payment_attempt_id', 'finance_payment_id',
        'partner_service_id', 'customer_no', 'virtual_account_no', 'trx_id', 'payment_request_id', 'reference_no',
        'journal_num', 'paid_amount', 'paid_amount_value', 'paid_currency', 'total_amount', 'total_amount_value',
        'total_currency', 'event_occurred_at', 'event_time_value',
        'event_key', 'notification_fingerprint', 'verification_status', 'processing_status', 'reconciliation_status',
        'correlation_id', 'safe_callback_metadata', 'processed_at', 'error_code',
    ];

    protected function casts(): array
    {
        return [
            'deployment_mode_version' => 'integer',
            'paid_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'event_occurred_at' => 'immutable_datetime',
            'safe_callback_metadata' => 'array',
            'processed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<BtnVirtualAccount, $this> */
    public function virtualAccount(): BelongsTo
    {
        return $this->belongsTo(BtnVirtualAccount::class, 'btn_va_lifecycle_account_id');
    }

    /** @return BelongsTo<FinanceBill, $this> */
    public function financeBill(): BelongsTo
    {
        return $this->belongsTo(FinanceBill::class);
    }

    /** @return BelongsTo<FinancePaymentAttempt, $this> */
    public function financePaymentAttempt(): BelongsTo
    {
        return $this->belongsTo(FinancePaymentAttempt::class);
    }

    /** @return BelongsTo<FinancePayment, $this> */
    public function financePayment(): BelongsTo
    {
        return $this->belongsTo(FinancePayment::class);
    }

    /** @return HasOne<BtnVaInquiry, $this> */
    public function inquiry(): HasOne
    {
        return $this->hasOne(BtnVaInquiry::class, 'btn_payment_event_id');
    }
}
