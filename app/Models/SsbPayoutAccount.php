<?php

namespace App\Models;

use Database\Factories\SsbPayoutAccountFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $bank_name
 * @property string $account_number
 * @property string $account_holder_name
 * @property bool $is_default
 */
class SsbPayoutAccount extends Model
{
    /** @use HasFactory<SsbPayoutAccountFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = ['tenant_id', 'bank_name', 'account_number', 'account_holder_name', 'is_default', 'updated_by_user_id'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function maskedAccountNumber(): string
    {
        $number = $this->account_number;

        return strlen($number) <= 4 ? $number : str_repeat('•', strlen($number) - 4) . substr($number, -4);
    }
}
