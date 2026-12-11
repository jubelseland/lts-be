<?php

namespace App\Models;

use Database\Factories\PlatformPaymentMethodFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The payment method list owned by the platform. Every SSB holds a synchronised copy in
 * `payment_methods`, which keeps payment history and the PWA API ids stable.
 *
 * @property string $id
 * @property string $code
 * @property string $name
 * @property int $sort_order
 * @property bool $is_active
 */
class PlatformPaymentMethod extends Model
{
    /** @use HasFactory<PlatformPaymentMethodFactory> */
    use HasFactory;

    use HasUuids;

    /** @var list<string> Codes the payment flows look up by name. */
    public const array REQUIRED_CODES = ['qris', 'va'];

    protected $fillable = ['code', 'name', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saved(function (PlatformPaymentMethod $method): void {
            $method->syncToTenants();
        });

        static::deleting(function (PlatformPaymentMethod $method): void {
            $restriction = $method->deletionRestriction();

            if ($restriction !== null) {
                throw new LogicException($restriction);
            }
        });

        static::deleted(function (PlatformPaymentMethod $method): void {
            PaymentMethod::query()->where('code', $method->code)->delete();
        });
    }

    public static function isEnabled(string $code): bool
    {
        return ! static::query()->where('code', $code)->where('is_active', false)->exists();
    }

    /** Make one SSB match the platform list, switching off anything the platform does not have. */
    public static function syncTenant(string $tenantId): void
    {
        DB::transaction(function () use ($tenantId): void {
            $methods = static::query()->get();

            foreach ($methods as $method) {
                $method->copyToTenant($tenantId);
            }

            PaymentMethod::query()
                ->where('tenant_id', $tenantId)
                ->whereNotIn('code', $methods->pluck('code'))
                ->update(['is_active' => false]);
        });
    }

    public function syncToTenants(): void
    {
        DB::transaction(function (): void {
            Tenant::query()->pluck('id')->each(fn (string $tenantId) => $this->copyToTenant($tenantId));
        });
    }

    public function deletionRestriction(): ?string
    {
        if (in_array($this->code, self::REQUIRED_CODES, true)) {
            return 'Metode ini dipakai alur pembayaran dan tidak dapat dihapus. Nonaktifkan bila tidak ingin ditampilkan.';
        }

        if (PaymentMethod::query()->where('code', $this->code)->whereHas('paymentAttempts')->exists()) {
            return 'Metode pembayaran tidak dapat dihapus karena sudah digunakan pada transaksi pembayaran.';
        }

        return null;
    }

    private function copyToTenant(string $tenantId): void
    {
        PaymentMethod::query()->updateOrCreate(
            ['tenant_id' => $tenantId, 'code' => $this->code],
            ['name' => $this->name, 'sort_order' => $this->sort_order, 'is_active' => $this->is_active],
        );
    }
}
