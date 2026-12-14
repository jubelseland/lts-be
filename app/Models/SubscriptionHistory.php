<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $tenant_subscription_id
 * @property string|null $actor_type
 * @property string|null $actor_id
 * @property string $action
 * @property array<string, mixed>|null $before
 * @property array<string, mixed> $after
 */
class SubscriptionHistory extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['tenant_subscription_id', 'actor_type', 'actor_id', 'action', 'before', 'after'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array'];
    }

    /** @return BelongsTo<TenantSubscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(TenantSubscription::class, 'tenant_subscription_id');
    }
}
