<?php

namespace App\Models;

use App\Enums\BtnVaOperationStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property BtnVaOperationStatus $status
 * @property array<string>|null $provider_request_ids
 * @property array<string, mixed>|null $request_payload_encrypted
 * @property array<string, mixed>|null $response_payload_encrypted
 * @property array<string, mixed>|null $previous_state_encrypted
 */
class BtnVaOperation extends Model
{
    use HasUuids;

    protected $table = 'btn_va_lifecycle_operations';

    protected $fillable = [
        'tenant_id', 'btn_payer_identity_id', 'btn_va_lifecycle_account_id', 'finance_bill_id',
        'finance_payment_attempt_id', 'operation', 'idempotency_key', 'external_id', 'trx_id',
        'status', 'response_code', 'response_message', 'deployment_mode', 'deployment_mode_version',
        'provider_request_ids',
        'merchant_owner_type', 'merchant_owner_tenant_id', 'merchant_owner_key', 'recipient_route',
        'current_account_no_encrypted', 'destination_version', 'request_payload_encrypted',
        'response_payload_encrypted', 'previous_state_encrypted', 'sent_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => BtnVaOperationStatus::class,
            'provider_request_ids' => 'array',
            'deployment_mode_version' => 'integer',
            'destination_version' => 'integer',
            'current_account_no_encrypted' => 'encrypted',
            'request_payload_encrypted' => 'encrypted:array',
            'response_payload_encrypted' => 'encrypted:array',
            'previous_state_encrypted' => 'encrypted:array',
            'sent_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<BtnPayerIdentity, $this> */
    public function payerIdentity(): BelongsTo
    {
        return $this->belongsTo(BtnPayerIdentity::class, 'btn_payer_identity_id');
    }

    /** @return BelongsTo<BtnVirtualAccount, $this> */
    public function virtualAccount(): BelongsTo
    {
        return $this->belongsTo(BtnVirtualAccount::class, 'btn_va_lifecycle_account_id');
    }
}
