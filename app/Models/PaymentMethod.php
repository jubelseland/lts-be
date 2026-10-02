<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class PaymentMethod extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['tenant_id', 'code', 'name', 'sort_order', 'is_active'];

    protected $casts = ['sort_order' => 'integer', 'is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::deleting(function (PaymentMethod $paymentMethod): void {
            if ($paymentMethod->hasPaymentAttempts()) {
                throw new LogicException($paymentMethod->deletionRestrictionMessage());
            }
        });
    }

    /** @return list<array{code: string, name: string, sort_order: int}> */
    public static function defaultDefinitions(): array
    {
        return [
            ['code' => 'cash', 'name' => 'Tunai', 'sort_order' => 1],
            ['code' => 'transfer', 'name' => 'Transfer Bank', 'sort_order' => 2],
            ['code' => 'qris', 'name' => 'QRIS', 'sort_order' => 3],
            ['code' => 'va', 'name' => 'Virtual Account', 'sort_order' => 4],
            ['code' => 'credit_card', 'name' => 'Kartu Kredit', 'sort_order' => 5],
        ];
    }

    public static function seedDefaultsForTenant(string $tenantId): void
    {
        foreach (static::defaultDefinitions() as $method) {
            static::query()->updateOrCreate(
                ['tenant_id' => $tenantId, 'code' => $method['code']],
                [...$method, 'is_active' => true],
            );
        }
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function paymentAttempts(): HasMany
    {
        return $this->hasMany(FinancePaymentAttempt::class);
    }

    public function hasPaymentAttempts(): bool
    {
        return array_key_exists('payment_attempts_count', $this->getAttributes())
            ? (int) $this->getAttribute('payment_attempts_count') > 0
            : $this->paymentAttempts()->exists();
    }

    public function deletionRestrictionMessage(): string
    {
        return 'Metode pembayaran tidak dapat dihapus karena sudah digunakan pada transaksi pembayaran.';
    }
}
