<?php

namespace App\Models;

use App\Support\TenantTimezone;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Proof of payment for a settled bill. Its number and issue date are fixed when the bill is paid,
 * and its PDF is rendered once and never regenerated, so later logo or template changes leave it intact.
 */
class FinanceBillReceipt extends Model
{
    /** @use HasFactory<\Database\Factories\FinanceBillReceiptFactory> */
    use HasFactory;

    use HasUuids;

    public const DISK = 'finance-receipts';

    protected $fillable = ['tenant_id', 'finance_bill_id', 'receipt_number', 'issued_at', 'file_path', 'file_sha256', 'file_size'];

    protected $casts = ['issued_at' => 'datetime', 'file_size' => 'integer'];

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

    public function hasStoredPdf(): bool
    {
        return filled($this->file_path) && filled($this->file_sha256);
    }

    /** Issues the receipt of a paid bill, or returns the one it already has. The caller must hold a lock on the bill. */
    public static function issueFor(FinanceBill $bill): self
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Receipts must be issued inside the transaction that locks the bill.');
        }

        $existing = static::query()->where('finance_bill_id', $bill->getKey())->first();

        if ($existing !== null) {
            return $existing;
        }

        $issuedAt = CarbonImmutable::now();

        return static::query()->create([
            'tenant_id' => $bill->tenant_id,
            'finance_bill_id' => $bill->getKey(),
            'receipt_number' => self::nextNumber((string) $bill->tenant_id, $issuedAt),
            'issued_at' => $issuedAt,
        ]);
    }

    /** Numbers run per academy and month, e.g. KW/2026/12/001, using the academy's local calendar. */
    public static function nextNumber(string $tenantId, CarbonInterface $issuedAt): string
    {
        $date = CarbonImmutable::instance($issuedAt)->setTimezone(TenantTimezone::forTenantId($tenantId));
        $prefix = 'KW/' . $date->format('Y') . '/' . $date->format('m') . '/';
        $connection = DB::connection();

        if ($connection->getDriverName() === 'pgsql') {
            $connection->statement(
                'SELECT pg_advisory_xact_lock(hashtext(?), ?)',
                ['finance_bill_receipt:' . $tenantId, (int) $date->format('Ym')],
            );
        }

        $lastSequence = static::query()
            ->where('tenant_id', $tenantId)
            ->where('receipt_number', 'like', $prefix . '%')
            ->pluck('receipt_number')
            ->map(fn (string $number): int => (int) substr($number, strlen($prefix)))
            ->max() ?? 0;

        return $prefix . str_pad((string) ($lastSequence + 1), 3, '0', STR_PAD_LEFT);
    }
}
