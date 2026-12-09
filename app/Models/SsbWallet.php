<?php

namespace App\Models;

use Database\Factories\SsbWalletFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $tenant_id
 * @property int $balance_amount
 */
class SsbWallet extends Model
{
    /** @use HasFactory<SsbWalletFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = ['tenant_id', 'balance_amount'];

    protected function casts(): array
    {
        return ['balance_amount' => 'integer'];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return HasMany<SsbWalletEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(SsbWalletEntry::class);
    }
}
