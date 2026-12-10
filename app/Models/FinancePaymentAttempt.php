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
        'proof_path', 'proof_original_name', 'proof_mime_type', 'proof_file_size', 'paid_at', 'reference', 'notes',
        'payer_fee_amount', 'mdr_amount', 'platform_fee_amount', 'receiver_net_amount', 'mdr_basis_points', 'payer_share_basis_points',
        'payment_fee_policy_id', 'payment_fee_policy_version', 'reviewed_by_platform_user_id', 'reviewed_at', 'rejection_reason',
    ];

    public const string PROVIDER_PLATFORM_QRIS = 'qris_platform';

    protected $casts = [
        'amount' => 'decimal:2', 'expires_at' => 'datetime', 'callback_payload' => 'array', 'deployment_mode_version' => 'integer', 'destination_version' => 'integer',
        'paid_at' => 'datetime', 'reviewed_at' => 'datetime', 'proof_file_size' => 'integer',
        'payer_fee_amount' => 'integer', 'mdr_amount' => 'integer', 'platform_fee_amount' => 'integer', 'receiver_net_amount' => 'integer',
        'mdr_basis_points' => 'integer', 'payer_share_basis_points' => 'integer', 'payment_fee_policy_version' => 'integer',
    ];

    public function isPlatformQris(): bool
    {
        return $this->provider === self::PROVIDER_PLATFORM_QRIS;
    }

    public function principalAmount(): int
    {
        return (int) round((float) $this->amount);
    }

    public function grossAmount(): int
    {
        return $this->principalAmount() + (int) $this->payer_fee_amount;
    }

    public function netReceivedAmount(): int
    {
        return (int) ($this->receiver_net_amount ?? $this->principalAmount());
    }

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
