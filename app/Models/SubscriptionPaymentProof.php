<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\SubscriptionPaymentProofFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A transfer proof an SSB uploaded for a subscription invoice. The file is private.
 *
 * @property string $id
 * @property string $invoice_id
 * @property string $tenant_id
 * @property string|null $platform_qris_id
 * @property string $proof_path
 * @property string $proof_original_name
 * @property string $proof_mime_type
 * @property int $proof_file_size
 * @property string $status
 * @property string|null $rejection_reason
 * @property string|null $submitted_by_user_id
 * @property string|null $reviewed_by_platform_user_id
 * @property CarbonImmutable|null $reviewed_at
 * @property CarbonImmutable $created_at
 */
class SubscriptionPaymentProof extends Model
{
    /** @use HasFactory<SubscriptionPaymentProofFactory> */
    use HasFactory;

    use HasUuids;

    public const string STATUS_PENDING = 'pending';

    public const string STATUS_APPROVED = 'approved';

    public const string STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'invoice_id',
        'tenant_id',
        'platform_qris_id',
        'proof_path',
        'proof_original_name',
        'proof_mime_type',
        'proof_file_size',
        'status',
        'rejection_reason',
        'submitted_by_user_id',
        'reviewed_by_platform_user_id',
        'reviewed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'proof_file_size' => 'integer',
            'reviewed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<SubscriptionInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SubscriptionInvoice::class, 'invoice_id');
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<User, $this> */
    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_user_id');
    }
}
